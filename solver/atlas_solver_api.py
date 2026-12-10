#!/usr/bin/env python3
"""
Astronet Atlas - solver API
===========================

A small web service for your own astrometry.net server. It answers the same
requests as nova.astrometry.net (the part of its API that the Astronet Atlas
phpBB extension uses), runs solve-field on each image, and finds the deep-sky
objects in the field from the free OpenNGC catalogue.

Only the Python standard library is used. Requires solve-field (astrometry.net)
and index files on the same machine.

Settings (environment variables, e.g. in /etc/atlas-solver.env):
    ATLAS_API_KEY      required: the key the extension logs in with
    ATLAS_PORT         port to listen on (default 8080)
    ATLAS_BIND         address to listen on (default 0.0.0.0)
    ATLAS_DATA         working folder (default /var/lib/atlas-solver)
    ATLAS_CPULIMIT     max seconds per image, split over two attempts (default 180)
    ATLAS_DOWNSAMPLE   solve-field --downsample, or auto (default auto)
    ATLAS_HELPERS      auto | on | off: solve-field's uniformize/removelines steps (default auto)
    ATLAS_SOLVE_ARGS   extra solve-field arguments (default empty)
    ATLAS_MAX_UPLOAD   max upload in MB (default 25)
    ATLAS_KEEP_DAYS    delete finished jobs after this many days (default 7)

Endpoints (nova-compatible):
    POST /api/login                      request-json {"apikey": ...}
    POST /api/upload                     multipart: request-json + file
    GET  /api/submissions/<id>
    GET  /api/jobs/<id>
    GET  /api/jobs/<id>/calibration/
    GET  /api/jobs/<id>/annotations/
    GET  /wcs_file/<id>

License: GNU GPL v2. Object data: OpenNGC by Mattia Verga (CC BY-SA 4.0).
"""

import csv
import email.parser
import email.policy
import hmac
import io
import json
import math
import os
import queue
import re
import secrets
import shlex
import shutil
import struct
import subprocess
import sys
import threading
import time
import urllib.parse
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

VERSION = "0.2.0"

API_KEY = os.environ.get("ATLAS_API_KEY", "")
PORT = int(os.environ.get("ATLAS_PORT", "8080"))
BIND = os.environ.get("ATLAS_BIND", "0.0.0.0")
DATA = os.environ.get("ATLAS_DATA", "/var/lib/atlas-solver")
CPULIMIT = int(os.environ.get("ATLAS_CPULIMIT", "180"))       # i alt pr. billede (fordeles på to forsøg)
DOWNSAMPLE = os.environ.get("ATLAS_DOWNSAMPLE", "auto")        # "auto" = efter billedets størrelse
HELPERS = os.environ.get("ATLAS_HELPERS", "auto")              # solve-fields hjælpetrin (uniformize, removelines)
SOLVE_ARGS = shlex.split(os.environ.get("ATLAS_SOLVE_ARGS", ""))
MAX_UPLOAD = int(float(os.environ.get("ATLAS_MAX_UPLOAD", "25")) * 1024 * 1024)
KEEP_DAYS = float(os.environ.get("ATLAS_KEEP_DAYS", "7"))
SOLVE_FIELD = shutil.which("solve-field") or "/usr/bin/solve-field"

JOBS_DIR = os.path.join(DATA, "jobs")
CATALOG_DIR = os.path.join(DATA, "openngc")
OPENNGC_URL = "https://raw.githubusercontent.com/mattiaverga/OpenNGC/master/database_files/"
SESSION_HOURS = 24

# Object types from OpenNGC that are worth showing (no single stars, duplicates etc.)
KEEP_TYPES = {"G", "GPair", "GTrpl", "GGroup", "OCl", "GCl", "Cl+N", "PN", "HII",
              "DrkN", "EmN", "Neb", "RfN", "SNR"}

sessions = {}
sessions_lock = threading.Lock()
id_lock = threading.Lock()
work_queue = queue.Queue()
catalog = []


def log(msg):
    print(time.strftime("%Y-%m-%d %H:%M:%S"), msg, flush=True)


# ============================================================ WCS and geometry

def parse_fits_header(raw):
    """Primary header of a FITS file as a dict."""
    header = {}
    for i in range(0, len(raw) - 79, 80):
        card = raw[i:i + 80].decode("ascii", "replace")
        key = card[:8].strip()
        if key == "END":
            return header
        if not key or card[8:10] != "= ":
            continue
        val = card[10:].strip()
        if val.startswith("'"):
            m = re.match(r"'((?:[^']|'')*)'", val)
            if m:
                header[key] = m.group(1).replace("''", "'").rstrip()
            continue
        val = val.split("/", 1)[0].strip()
        if val in ("T", "F"):
            header[key] = val == "T"
            continue
        try:
            header[key] = int(val)
        except ValueError:
            try:
                header[key] = float(val.replace("D", "E"))
            except ValueError:
                header[key] = val
    raise ValueError("FITS header without END")


class Wcs:
    """TAN (gnomonic) projection. SIP distortion is ignored."""

    def __init__(self, h):
        self.crval1 = math.radians(h["CRVAL1"])
        self.crval2 = math.radians(h["CRVAL2"])
        self.crpix1 = h["CRPIX1"]
        self.crpix2 = h["CRPIX2"]
        self.cd = (h["CD1_1"], h["CD1_2"], h["CD2_1"], h["CD2_2"])
        a, b, c, d = self.cd
        self.det = a * d - b * c
        self.w = int(h["IMAGEW"])
        self.h = int(h["IMAGEH"])

    def pix2world(self, x, y):
        """FITS pixel (1-based) -> (ra, dec) in degrees."""
        a, b, c, d = self.cd
        dx, dy = x - self.crpix1, y - self.crpix2
        xi = math.radians(a * dx + b * dy)
        eta = math.radians(c * dx + d * dy)
        rho = math.hypot(xi, eta)
        if rho == 0:
            return math.degrees(self.crval1) % 360, math.degrees(self.crval2)
        cc = math.atan(rho)
        dec0 = self.crval2
        dec = math.asin(math.cos(cc) * math.sin(dec0) + eta * math.sin(cc) * math.cos(dec0) / rho)
        ra = self.crval1 + math.atan2(xi * math.sin(cc),
                                      rho * math.cos(dec0) * math.cos(cc) - eta * math.sin(dec0) * math.sin(cc))
        return math.degrees(ra) % 360, math.degrees(dec)

    def world2pix(self, ra, dec):
        """(ra, dec) in degrees -> FITS pixel (1-based), or None if behind the tangent point."""
        ra, dec = math.radians(ra), math.radians(dec)
        dec0 = self.crval2
        dra = ra - self.crval1
        cosc = math.sin(dec0) * math.sin(dec) + math.cos(dec0) * math.cos(dec) * math.cos(dra)
        if cosc <= 0:
            return None
        xi = math.degrees(math.cos(dec) * math.sin(dra) / cosc)
        eta = math.degrees((math.cos(dec0) * math.sin(dec) - math.sin(dec0) * math.cos(dec) * math.cos(dra)) / cosc)
        a, b, c, d = self.cd
        dx = (d * xi - b * eta) / self.det
        dy = (-c * xi + a * eta) / self.det
        return self.crpix1 + dx, self.crpix2 + dy

    def calibration(self):
        """The same fields as nova's /calibration/."""
        ra, dec = self.pix2world((self.w + 1) / 2.0, (self.h + 1) / 2.0)
        corners = [self.pix2world(x, y) for x, y in
                   ((0.5, 0.5), (self.w + 0.5, 0.5), (0.5, self.h + 0.5), (self.w + 0.5, self.h + 0.5))]
        radius = max(separation(ra, dec, cra, cdec) for cra, cdec in corners)
        pixscale = math.sqrt(abs(self.det)) * 3600.0
        # "Up" in the image as degrees east of north (same convention as solve-field's log)
        a, b, c, d = self.cd
        up_xi, up_eta = b, d
        orientation = math.degrees(math.atan2(up_xi, up_eta)) % 360
        return {
            "ra": ra, "dec": dec, "radius": radius, "pixscale": pixscale,
            "orientation": orientation, "parity": 1.0 if self.det < 0 else -1.0,
        }


def separation(ra1, dec1, ra2, dec2):
    """Angular distance in degrees."""
    ra1, dec1, ra2, dec2 = map(math.radians, (ra1, dec1, ra2, dec2))
    s = math.sin((dec2 - dec1) / 2) ** 2 + math.cos(dec1) * math.cos(dec2) * math.sin((ra2 - ra1) / 2) ** 2
    return math.degrees(2 * math.asin(min(1.0, math.sqrt(s))))


# ============================================================ OpenNGC catalogue

def _hms(s):
    h, m, sec = (float(p) for p in s.split(":"))
    return (h + m / 60 + sec / 3600) * 15


def _dms(s):
    sign = -1 if s.strip().startswith("-") else 1
    d, m, sec = (float(p) for p in s.strip().lstrip("+-").split(":"))
    return sign * (d + m / 60 + sec / 3600)


def _pretty(name):
    """NGC0224 -> NGC 224, IC0434 -> IC 434, M045 -> M 45, B033 -> B 33."""
    m = re.match(r"^([A-Za-z]+)0*(\d+)(.*)$", name)
    return f"{m.group(1)} {m.group(2)}{m.group(3)}" if m else name


def _num(s):
    try:
        return float(s)
    except (TypeError, ValueError):
        return None


def ensure_catalog():
    os.makedirs(CATALOG_DIR, exist_ok=True)
    for name in ("NGC.csv", "addendum.csv"):
        path = os.path.join(CATALOG_DIR, name)
        if not os.path.exists(path):
            log(f"Downloading OpenNGC {name}")
            urllib.request.urlretrieve(OPENNGC_URL + name, path + ".tmp")
            os.replace(path + ".tmp", path)


def load_catalog():
    objects = []
    for name in ("NGC.csv", "addendum.csv"):
        with open(os.path.join(CATALOG_DIR, name), newline="", encoding="utf-8") as f:
            for row in csv.DictReader(f, delimiter=";"):
                if row.get("Type") not in KEEP_TYPES or not row.get("RA") or not row.get("Dec"):
                    continue
                names = []
                if row.get("M"):
                    names.append(f"M {int(row['M'])}")
                names.append(_pretty(row["Name"]))
                for other in ("NGC", "IC"):
                    for n in (row.get(other) or "").split(","):
                        if n.strip():
                            names.append(_pretty(other + n.strip()))
                names += [n.strip() for n in (row.get("Common names") or "").split(",") if n.strip()]
                mag = _num(row.get("V-Mag")) or _num(row.get("B-Mag"))
                objects.append({
                    "ra": _hms(row["RA"]), "dec": _dms(row["Dec"]),
                    "size": _num(row.get("MajAx")) or 0.0, "mag": mag,
                    "messier": bool(row.get("M")), "names": list(dict.fromkeys(names)),
                })
    log(f"OpenNGC loaded: {len(objects)} objects")
    return objects


def annotations_for(wcs):
    """Objects inside the image, in nova's annotation format (0-based pixels)."""
    cal = wcs.calibration()
    fov_arcmin = max(wcs.w, wcs.h) * cal["pixscale"] / 60.0
    # Wider fields: only larger/brighter objects, so the image does not drown in labels
    min_size = max(0.5, fov_arcmin / 100.0)
    max_mag = 11.0 if fov_arcmin > 600 else 13.0 if fov_arcmin > 120 else 15.0
    out = []
    for o in catalog:
        if separation(cal["ra"], cal["dec"], o["ra"], o["dec"]) > cal["radius"]:
            continue
        if not (o["messier"] or o["size"] >= min_size or (o["mag"] is not None and o["mag"] <= max_mag)):
            continue
        p = wcs.world2pix(o["ra"], o["dec"])
        if p is None:
            continue
        x, y = p[0] - 1, p[1] - 1
        if not (0 <= x <= wcs.w - 1 and 0 <= y <= wcs.h - 1):
            continue
        out.append({
            "type": "ngc", "names": o["names"],
            "pixelx": round(x, 2), "pixely": round(y, 2),
            "radius": round(o["size"] * 30.0 / cal["pixscale"], 2),  # half the major axis, in pixels
        })
    return out


# ============================================================ jobs

def job_dir(job_id):
    return os.path.join(JOBS_DIR, str(int(job_id)))


def read_job(job_id):
    try:
        with open(os.path.join(job_dir(job_id), "job.json")) as f:
            return json.load(f)
    except (OSError, ValueError):
        return None


def write_job(job):
    path = os.path.join(job_dir(job["id"]), "job.json")
    with open(path + ".tmp", "w") as f:
        json.dump(job, f)
    os.replace(path + ".tmp", path)


def next_id():
    with id_lock:
        path = os.path.join(DATA, "next_id")
        try:
            with open(path) as f:
                n = int(f.read().strip())
        except (OSError, ValueError):
            n = 1
        with open(path, "w") as f:
            f.write(str(n + 1))
        return n


helpers_ok = HELPERS != "off"      # slås fra automatisk, hvis hjælpetrinene fejler på serveren


def image_size(path):
    """(bredde, højde) for JPEG/PNG uden ekstra biblioteker, eller None."""
    try:
        with open(path, "rb") as f:
            head = f.read(26)
            if head[:8] == b"\x89PNG\r\n\x1a\n":
                return struct.unpack(">II", head[16:24])
            if head[:2] != b"\xff\xd8":
                return None
            f.seek(2)
            while True:
                marker = f.read(2)
                if len(marker) < 2 or marker[0] != 0xFF:
                    return None
                if marker[1] in (0xC0, 0xC1, 0xC2, 0xC3, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCD, 0xCE, 0xCF):
                    f.read(3)
                    h, w = struct.unpack(">HH", f.read(4))
                    return w, h
                length = struct.unpack(">H", f.read(2))[0]
                f.seek(length - 2, 1)
    except (OSError, struct.error):
        return None


def plan_attempts(image):
    """Hvilke nedskaleringer der prøves, i rækkefølge. Billeder solves forskelligt:
    nogle kun i fuld opløsning, andre kun nedskaleret, så det andet bruges som andet forsøg."""
    if DOWNSAMPLE != "auto":
        return [int(DOWNSAMPLE)]
    size = image_size(image)
    longest = max(size) if size else 2000
    if longest <= 1600:
        return [1, 2]
    if longest <= 4500:
        return [2, 1]
    return [2, 4]


def run_solve(image, d, downsample, cpulimit, helpers):
    cmd = [SOLVE_FIELD, image, "--dir", d, "--out", "img", "--overwrite", "--no-plots",
           "--downsample", str(downsample), "--cpulimit", str(cpulimit),
           "--new-fits", "none", "--rdls", "none", "--corr", "none",
           "--match", "none", "--index-xyls", "none", "--temp-axy"]
    if not helpers:
        cmd += ["--no-remove-lines", "--uniformize", "0"]
    cmd += SOLVE_ARGS
    r = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                       timeout=cpulimit + 180, check=False)
    return r.stdout.decode("utf-8", "replace")


def solve_job(job):
    global helpers_ok
    d = job_dir(job["id"])
    image = os.path.join(d, job["file"])
    job["status"] = "solving"
    job["started"] = time.time()
    write_job(job)
    solved = False
    logs = []
    try:
        attempts = plan_attempts(image)
        per_try = max(30, CPULIMIT // len(attempts))
        for n, ds in enumerate(attempts, 1):
            out = run_solve(image, d, ds, per_try, helpers_ok)
            if helpers_ok and "Failed to run command" in out and ("removelines" in out or "uniformize" in out):
                # Hjælpetrinene virker ikke på denne server: slå dem fra og prøv samme forsøg igen
                helpers_ok = False
                log("solve-field's helper steps failed on this server - continuing without them")
                out = run_solve(image, d, ds, per_try, False)
            logs.append(f"===== attempt {n}: downsample {ds}, helpers {'on' if helpers_ok else 'off'} =====\n{out[-15000:]}")
            if os.path.exists(os.path.join(d, "img.solved")) and os.path.exists(os.path.join(d, "img.wcs")):
                solved = True
                job["attempt"] = n
                job["downsample"] = ds
                break

        if solved:
            with open(os.path.join(d, "img.wcs"), "rb") as f:
                wcs = Wcs(parse_fits_header(f.read()))
            cal = wcs.calibration()
            with open(os.path.join(d, "calibration.json"), "w") as f:
                json.dump(cal, f)
            ann = annotations_for(wcs)
            with open(os.path.join(d, "annotations.json"), "w") as f:
                json.dump({"annotations": ann}, f)
            job["status"] = "success"
            log(f"job {job['id']}: solved RA {cal['ra']:.3f} Dec {cal['dec']:+.3f}, "
                f"{cal['pixscale']:.2f}\"/px, {len(ann)} objects (attempt {job['attempt']}, downsample {job['downsample']})")
        else:
            job["status"] = "failure"
            log(f"job {job['id']}: not solved after {len(attempts)} attempt(s)")
    except Exception as e:  # noqa: BLE001 - one bad image must not stop the worker
        job["status"] = "failure"
        job["error"] = str(e)[:200]
        log(f"job {job['id']}: error {e}")
    finally:
        with open(os.path.join(d, "solve.log"), "w") as f:
            f.write("\n".join(logs))
        job["finished"] = time.time()
        write_job(job)
        if solved:
            try:
                os.remove(image)  # solvede billeder skal ikke gemmes; fejlede gemmes til fejlsøgning
            except OSError:
                pass


def worker():
    while True:
        job_id = work_queue.get()
        job = read_job(job_id)
        if job and job["status"] in ("queued", "solving"):
            solve_job(job)
        work_queue.task_done()


def janitor():
    """Deletes finished jobs after KEEP_DAYS and expired sessions."""
    while True:
        cutoff = time.time() - KEEP_DAYS * 86400
        for name in os.listdir(JOBS_DIR):
            job = read_job(name) if name.isdigit() else None
            if job and job.get("finished") and job["finished"] < cutoff:
                shutil.rmtree(job_dir(name), ignore_errors=True)
        with sessions_lock:
            now = time.time()
            for token in [t for t, exp in sessions.items() if exp < now]:
                del sessions[token]
        time.sleep(3600)


# ============================================================ HTTP

class Handler(BaseHTTPRequestHandler):
    server_version = "AstronetAtlasSolver/" + VERSION

    def log_message(self, fmt, *args):  # quieter access log
        if not self.path.startswith(("/api/jobs/", "/api/submissions/")):
            log(f"{self.client_address[0]} {fmt % args}")

    def send_json(self, data, code=200):
        body = json.dumps(data).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def error(self, msg, code=200):
        self.send_json({"status": "error", "errormessage": msg}, code)

    # ---------------------------------------------------------- GET

    def do_GET(self):
        path = urllib.parse.urlparse(self.path).path.rstrip("/")
        if path in ("", "/api"):
            body = f"Astronet Atlas solver {VERSION} is running.\n".encode()
            self.send_response(200)
            self.send_header("Content-Type", "text/plain; charset=utf-8")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)
            return
        if path == "/api/login":
            return self.error("use POST")

        m = re.fullmatch(r"/api/submissions/(\d+)", path)
        if m:
            job = read_job(m.group(1))
            if not job:
                return self.error("no such submission", 404)
            finished = job["status"] in ("success", "failure")
            return self.send_json({
                "jobs": [job["id"]], "job_calibrations": [],
                "processing_started": time.strftime("%Y-%m-%d %H:%M:%S", time.gmtime(job["created"])),
                "processing_finished": time.strftime("%Y-%m-%d %H:%M:%S", time.gmtime(job["finished"])) if finished else "",
            })

        m = re.fullmatch(r"/api/jobs/(\d+)(?:/(calibration|annotations))?", path)
        if m:
            job = read_job(m.group(1))
            if not job:
                return self.error("no such job", 404)
            if not m.group(2):
                return self.send_json({"status": job["status"] if job["status"] in ("success", "failure") else "solving"})
            if job["status"] != "success":
                return self.error("job not solved", 404)
            with open(os.path.join(job_dir(job["id"]), m.group(2) + ".json")) as f:
                return self.send_json(json.load(f))

        m = re.fullmatch(r"/wcs_file/(\d+)", path)
        if m:
            wcs_path = os.path.join(job_dir(m.group(1)), "img.wcs")
            if not os.path.exists(wcs_path):
                return self.error("no wcs", 404)
            with open(wcs_path, "rb") as f:
                body = f.read()
            self.send_response(200)
            self.send_header("Content-Type", "application/fits")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)
            return

        self.error("not found", 404)

    # ---------------------------------------------------------- POST

    def read_form(self):
        length = int(self.headers.get("Content-Length") or 0)
        if length > MAX_UPLOAD + 65536:
            raise ValueError("upload too large")
        body = self.rfile.read(length)
        ctype = self.headers.get("Content-Type", "")
        fields, files = {}, {}
        if ctype.startswith("multipart/form-data"):
            msg = email.parser.BytesParser(policy=email.policy.HTTP).parsebytes(
                b"Content-Type: " + ctype.encode() + b"\r\n\r\n" + body)
            for part in msg.iter_parts():
                name = part.get_param("name", header="content-disposition")
                filename = part.get_filename()
                payload = part.get_payload(decode=True) or b""
                if filename is not None:
                    files[name] = (filename, payload)
                else:
                    fields[name] = payload.decode("utf-8", "replace")
        else:
            for k, v in urllib.parse.parse_qs(body.decode("utf-8", "replace")).items():
                fields[k] = v[0]
        try:
            req = json.loads(fields.get("request-json", "{}"))
        except ValueError:
            req = {}
        return req, files

    def valid_session(self, token):
        with sessions_lock:
            exp = sessions.get(token or "")
            return exp is not None and exp > time.time()

    def do_POST(self):
        path = urllib.parse.urlparse(self.path).path.rstrip("/")
        try:
            req, files = self.read_form()
        except ValueError as e:
            return self.error(str(e), 413)

        if path == "/api/login":
            if not hmac.compare_digest(str(req.get("apikey", "")), API_KEY):
                log(f"{self.client_address[0]} login refused (bad apikey)")
                return self.error("bad apikey")
            token = secrets.token_hex(16)
            with sessions_lock:
                sessions[token] = time.time() + SESSION_HOURS * 3600
            return self.send_json({"status": "success", "message": "authenticated user", "session": token})

        if path == "/api/upload":
            if not self.valid_session(req.get("session")):
                return self.error("no session")
            if "file" not in files:
                return self.error("no file")
            filename, data = files["file"]
            if len(data) > MAX_UPLOAD:
                return self.error("upload too large", 413)
            ext = os.path.splitext(filename or "")[1].lower()
            if ext not in (".jpg", ".jpeg", ".png", ".fits", ".fit", ".fts", ".tif", ".tiff"):
                ext = ".jpg"
            job_id = next_id()
            d = job_dir(job_id)
            os.makedirs(d, exist_ok=True)
            with open(os.path.join(d, "input" + ext), "wb") as f:
                f.write(data)
            write_job({"id": job_id, "status": "queued", "file": "input" + ext,
                       "name": (filename or "")[:200], "created": time.time()})
            work_queue.put(job_id)
            log(f"job {job_id}: queued {filename!r} ({len(data) // 1024} KB), queue {work_queue.qsize()}")
            return self.send_json({"status": "success", "subid": job_id, "hash": ""})

        self.error("not found", 404)


def main():
    if len(API_KEY) < 12:
        sys.exit("Set ATLAS_API_KEY to a key of at least 12 characters (e.g. openssl rand -hex 24).")
    if not os.path.exists(SOLVE_FIELD):
        sys.exit("solve-field not found. Install astrometry.net first.")
    os.makedirs(JOBS_DIR, exist_ok=True)
    ensure_catalog()
    global catalog
    catalog = load_catalog()

    # Jobs that were waiting when the service stopped are picked up again
    for name in sorted(os.listdir(JOBS_DIR), key=lambda n: int(n) if n.isdigit() else 0):
        job = read_job(name) if name.isdigit() else None
        if job and job["status"] in ("queued", "solving"):
            job["status"] = "queued"
            write_job(job)
            work_queue.put(job["id"])

    threading.Thread(target=worker, daemon=True).start()
    threading.Thread(target=janitor, daemon=True).start()
    server = ThreadingHTTPServer((BIND, PORT), Handler)
    log(f"Astronet Atlas solver {VERSION} listening on {BIND}:{PORT}, {work_queue.qsize()} job(s) queued")
    server.serve_forever()


if __name__ == "__main__":
    main()
