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
    ATLAS_ADMIN_PASSWORD  password for the admin page at /admin (user "admin"); empty = no admin page
    ATLAS_KEEP_IMAGES  on | off: keep solved images (until KEEP_DAYS) so the admin page can show them (default on)
    ATLAS_FORUM_URL    the forum's address, e.g. https://www.astronet.dk/forum (links from the admin page to the atlas)

Endpoints (nova-compatible):
    POST /api/login                      request-json {"apikey": ...}
    POST /api/upload                     multipart: request-json + file
    GET  /api/submissions/<id>
    GET  /api/jobs/<id>
    GET  /api/jobs/<id>/calibration/
    GET  /api/jobs/<id>/annotations/
    GET  /wcs_file/<id>

Admin page (password, HTTP basic auth, user "admin"):
    GET  /admin                          status, statistics and the latest images
    GET  /admin/job/<id>                 one image: details, objects and solve-field's log
    GET  /admin/history.csv              every image the solver has finished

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

VERSION = "0.3.0"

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
ADMIN_PASSWORD = os.environ.get("ATLAS_ADMIN_PASSWORD", "")
KEEP_IMAGES = os.environ.get("ATLAS_KEEP_IMAGES", "on").lower() not in ("off", "0", "no", "false")
FORUM_URL = os.environ.get("ATLAS_FORUM_URL", "").rstrip("/")
STARTED = time.time()

JOBS_DIR = os.path.join(DATA, "jobs")
CATALOG_DIR = os.path.join(DATA, "openngc")
OPENNGC_URL = "https://raw.githubusercontent.com/mattiaverga/OpenNGC/master/database_files/"
SESSION_HOURS = 24

# Object types from OpenNGC that are worth showing (no single stars, duplicates etc.)
KEEP_TYPES = {"G", "GPair", "GTrpl", "GGroup", "OCl", "GCl", "Cl+N", "PN", "HII",
              "DrkN", "EmN", "Neb", "RfN", "SNR"}

HISTORY = os.path.join(DATA, "history.jsonl")
history_lock = threading.Lock()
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
        job["attempts"] = len(attempts)
        for n, ds in enumerate(attempts, 1):
            job["attempt_now"], job["downsample_now"], job["attempt_started"] = n, ds, time.time()
            write_job(job)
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
            job["cal"] = {k: round(v, 5) for k, v in cal.items()}
            job["field"] = [round(wcs.w * cal["pixscale"] / 60, 1), round(wcs.h * cal["pixscale"] / 60, 1)]   # bueminutter
            job["objects"] = [a["names"][0] for a in ann][:12]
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
        for k in ("attempt_now", "downsample_now", "attempt_started"):
            job.pop(k, None)
        write_job(job)
        add_history(job)
        if solved and not KEEP_IMAGES:
            try:
                os.remove(image)  # fejlede billeder gemmes altid (til fejlsøgning), solvede kun med ATLAS_KEEP_IMAGES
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


# ============================================================ history and admin page

HISTORY_FIELDS = ("id", "name", "status", "created", "started", "finished", "attempt", "downsample", "objects")


def add_history(job):
    """One line per finished image, kept after the job folder is deleted (for statistics)."""
    row = {k: job.get(k) for k in HISTORY_FIELDS}
    cal = job.get("cal") or {}
    row.update({"ra": cal.get("ra"), "dec": cal.get("dec"), "pixscale": cal.get("pixscale"), "error": job.get("error")})
    with history_lock:
        with open(HISTORY, "a") as f:
            f.write(json.dumps(row) + "\n")


def read_history():
    rows = []
    with history_lock:
        try:
            with open(HISTORY) as f:
                for line in f:
                    try:
                        rows.append(json.loads(line))
                    except ValueError:
                        pass
        except OSError:
            pass
    return rows


def seed_history():
    """First start with the admin page: add jobs that finished before the history file existed."""
    if os.path.exists(HISTORY):
        return
    for name in sorted(os.listdir(JOBS_DIR), key=lambda n: int(n) if n.isdigit() else 0):
        job = read_job(name) if name.isdigit() else None
        if job and job.get("finished") and job["status"] in ("success", "failure"):
            if job["status"] == "success" and "cal" not in job:
                try:
                    with open(os.path.join(job_dir(name), "calibration.json")) as f:
                        job["cal"] = json.load(f)
                    with open(os.path.join(job_dir(name), "annotations.json")) as f:
                        job["objects"] = [a["names"][0] for a in json.load(f)["annotations"]][:12]
                except (OSError, ValueError, KeyError, IndexError):
                    pass
            add_history(job)


def all_jobs():
    jobs = []
    for name in os.listdir(JOBS_DIR):
        job = read_job(name) if name.isdigit() else None
        if job:
            jobs.append(job)
    jobs.sort(key=lambda j: -int(j["id"]))
    return jobs


def job_image(job):
    path = os.path.join(job_dir(job["id"]), job.get("file", ""))
    return path if job.get("file") and os.path.exists(path) else None


_cache = {}


def cached(key, seconds, fn):
    hit = _cache.get(key)
    if hit and hit[0] > time.time():
        return hit[1]
    val = fn()
    _cache[key] = (time.time() + seconds, val)
    return val


def index_files():
    """Number and size of the astrometry.net index files (from /etc/astrometry.cfg)."""
    dirs = []
    try:
        with open("/etc/astrometry.cfg") as f:
            for line in f:
                parts = line.split()
                if len(parts) >= 2 and parts[0] == "add_path":
                    dirs.append(parts[1])
    except OSError:
        dirs = ["/usr/share/astrometry", "/usr/local/astrometry/data"]
    n = size = 0
    series = set()
    for d in dirs:
        try:
            for name in os.listdir(d):
                if name.startswith("index-") and name.endswith(".fits"):
                    n += 1
                    size += os.path.getsize(os.path.join(d, name))
                    m = re.match(r"index-(\d{4})", name)
                    if m:
                        series.add(m.group(1))
        except OSError:
            pass
    return {"n": n, "gb": size / 1e9, "dirs": dirs, "series": sorted(series)}


def series_ranges(series):
    """['4107', '4108', ..., '4119', '4202'] -> '4107–4119, 4202'"""
    nums = sorted({int(x) for x in series})
    out, start = [], None
    for i, n in enumerate(nums):
        if start is None:
            start = n
        if i + 1 == len(nums) or nums[i + 1] != n + 1:
            out.append(str(start) if start == n else f"{start}–{n}")
            start = None
    return ", ".join(out)


def job_cal(job):
    """Calibration for a solved job (older jobs only have it in calibration.json)."""
    if job.get("cal") or job.get("status") != "success":
        return job.get("cal")
    try:
        with open(os.path.join(job_dir(job["id"]), "calibration.json")) as f:
            job["cal"] = json.load(f)
        with open(os.path.join(job_dir(job["id"]), "annotations.json")) as f:
            job.setdefault("objects", [a["names"][0] for a in json.load(f)["annotations"]][:12])
    except (OSError, ValueError, KeyError, IndexError):
        pass
    return job.get("cal")


def solve_field_version():
    try:
        out = subprocess.run([SOLVE_FIELD, "--version"], stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                             timeout=10, check=False).stdout.decode("utf-8", "replace").strip()
        return out.splitlines()[-1] if out else "?"
    except (OSError, subprocess.SubprocessError):
        return "?"


def system_info():
    info = {"cpus": os.cpu_count() or 1, "load": os.getloadavg()}
    try:
        mem = {}
        with open("/proc/meminfo") as f:
            for line in f:
                k, v = line.split(":", 1)
                mem[k] = int(v.split()[0]) * 1024
        info["mem_total"], info["mem_avail"] = mem.get("MemTotal", 0), mem.get("MemAvailable", 0)
        info["swap_total"], info["swap_free"] = mem.get("SwapTotal", 0), mem.get("SwapFree", 0)
    except (OSError, ValueError):
        pass
    du = shutil.disk_usage(DATA)
    info["disk_total"], info["disk_free"] = du.total, du.free
    try:
        with open("/proc/uptime") as f:
            info["uptime"] = float(f.read().split()[0])
    except (OSError, ValueError):
        pass
    used = 0
    for root, _dirs, files in os.walk(JOBS_DIR):
        for name in files:
            try:
                used += os.path.getsize(os.path.join(root, name))
            except OSError:
                pass
    info["jobs_bytes"] = used
    return info


def thumbnail(job):
    """A small JPEG (cached in the job folder). Uses Pillow if installed, otherwise None."""
    src = job_image(job)
    if not src:
        return None
    dst = os.path.join(job_dir(job["id"]), "thumb.jpg")
    if os.path.exists(dst):
        return dst
    try:
        from PIL import Image  # python3-pil, optional
        with Image.open(src) as im:
            im.thumbnail((480, 480))
            im.convert("RGB").save(dst, "JPEG", quality=82)
        return dst
    except Exception:  # noqa: BLE001 - no Pillow or an odd image: show the original instead
        return None


def esc(s):
    import html
    return html.escape(str(s if s is not None else ""), quote=True)


def fmt_dur(sec):
    if sec is None:
        return ""
    sec = int(sec)
    if sec < 60:
        return f"{sec} s"
    if sec < 3600:
        return f"{sec // 60} min {sec % 60:02d} s"
    if sec < 86400:
        return f"{sec // 3600} h {sec % 3600 // 60:02d} min"
    return f"{sec // 86400} d {sec % 86400 // 3600} h"


def fmt_bytes(n):
    for unit in ("B", "KB", "MB", "GB", "TB"):
        if n < 1024 or unit == "TB":
            return f"{n:.0f} {unit}" if unit in ("B", "KB") else f"{n:.1f} {unit}"
        n /= 1024.0


def fmt_ra(ra):
    h = ra / 15.0
    return f"{int(h):02d}h {int(h * 60 % 60):02d}m {h * 3600 % 60:04.1f}s"


def fmt_dec(dec):
    sign = "-" if dec < 0 else "+"
    a = abs(dec)
    return f"{sign}{int(a):02d}° {int(a * 60 % 60):02d}′ {a * 3600 % 60:02.0f}″"


def t(ts):
    """A time the browser shows in local time."""
    if not ts:
        return ""
    return f'<time data-t="{int(ts)}">{time.strftime("%Y-%m-%d %H:%M", time.gmtime(ts))} UTC</time>'


def atlas_link(cal):
    if not FORUM_URL or not cal:
        return ""
    fov = max(0.2, min(60.0, cal.get("radius", 1) * 3))
    return (f'<a href="{esc(FORUM_URL)}/app.php/atlas?ra={cal["ra"]:.4f}&amp;dec={cal["dec"]:.4f}&amp;fov={fov:.2f}" '
            f'target="_blank" rel="noopener">Show in Astronet Atlas</a>')


STATUS_LABEL = {"queued": "Waiting", "solving": "Solving", "success": "Solved", "failure": "Failed"}

ADMIN_CSS = """
:root { color-scheme: dark; }
* { box-sizing: border-box; }
body { margin: 0; background: #14181e; color: #d5dae1; font: 14px/1.45 system-ui, -apple-system, Segoe UI, Roboto, sans-serif; }
a { color: #8fbfef; text-decoration: none; } a:hover { color: #c3defa; text-decoration: underline; }
header { background: #1d2229; border-bottom: 1px solid #333b46; padding: 12px 20px; display: flex; gap: 16px; align-items: baseline; flex-wrap: wrap; }
header h1 { font-size: 18px; margin: 0; color: #fff; } header .sub { color: #8d99a8; font-size: 13px; }
main { padding: 16px 20px 40px; max-width: 1500px; margin: 0 auto; }
h2 { font-size: 15px; color: #fff; margin: 22px 0 10px; }
.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 12px; }
.box { background: #1d2229; border: 1px solid #333b46; border-radius: 8px; padding: 12px 14px; }
.box h3 { margin: 0 0 6px; font-size: 12px; text-transform: uppercase; letter-spacing: .05em; color: #8d99a8; font-weight: 600; }
.big { font-size: 26px; color: #fff; font-weight: 600; line-height: 1.15; }
.muted { color: #8d99a8; } .small { font-size: 12px; }
.ok { color: #6fd49a; } .bad { color: #ff7a6b; } .warn { color: #f2c46d; }
.bar { height: 7px; background: #2b323c; border-radius: 4px; overflow: hidden; margin-top: 6px; }
.bar i { display: block; height: 100%; background: #4f8fd6; }
.now { display: flex; gap: 14px; align-items: center; }
.now img { width: 130px; height: 90px; object-fit: cover; border-radius: 5px; background: #000; }
nav.tabs { display: flex; gap: 6px; flex-wrap: wrap; margin: 18px 0 12px; }
nav.tabs a { padding: 6px 12px; border-radius: 16px; background: #1d2229; border: 1px solid #333b46; color: #c9d1db; }
nav.tabs a.on { background: #2c4f9e; border-color: #2c4f9e; color: #fff; }
.cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 12px; }
.card { background: #1d2229; border: 1px solid #333b46; border-radius: 8px; overflow: hidden; display: flex; flex-direction: column; }
.card .img { display: block; aspect-ratio: 4 / 3; background: #07090c; }
.card .img img { width: 100%; height: 100%; object-fit: cover; display: block; }
.card .img .none { display: flex; height: 100%; align-items: center; justify-content: center; color: #59636f; font-size: 12px; }
.card .body { padding: 9px 11px 11px; font-size: 12.5px; }
.card .name { font-weight: 600; color: #fff; word-break: break-all; }
.badge { display: inline-block; padding: 1px 7px; border-radius: 9px; font-size: 11px; font-weight: 600; margin-right: 5px; }
.b-success { background: #1f6b44; color: #d9ffe8; } .b-failure { background: #8a2a20; color: #ffe2dd; }
.b-queued { background: #4c5563; color: #eef; } .b-solving { background: #a86a1c; color: #fff4e2; }
table.kv { border-collapse: collapse; } table.kv td { padding: 3px 14px 3px 0; vertical-align: top; } table.kv td:first-child { color: #8d99a8; white-space: nowrap; }
pre { background: #0b0e12; border: 1px solid #2b323c; border-radius: 6px; padding: 10px; overflow: auto; max-height: 520px; font-size: 12px; color: #b8c2ce; white-space: pre-wrap; }
.detail { display: grid; grid-template-columns: minmax(0, 3fr) minmax(280px, 2fr); gap: 18px; }
.detail img.main { width: 100%; border-radius: 6px; background: #000; }
.chips span { display: inline-block; background: #26303c; border-radius: 10px; padding: 1px 8px; margin: 0 4px 4px 0; font-size: 12px; }
.pager { margin: 16px 0; display: flex; gap: 8px; }
svg.chart text { fill: #8d99a8; font-size: 10px; }

.wide { grid-column: span 2; }
@media (max-width: 600px) { .wide { grid-column: auto; } .now img { width: 90px; height: 64px; } }
@media (max-width: 800px) { .detail { grid-template-columns: 1fr; } main { padding: 12px; } }
"""

ADMIN_JS = """
document.querySelectorAll('time[data-t]').forEach(function (e) {
  var d = new Date(parseInt(e.getAttribute('data-t'), 10) * 1000);
  e.textContent = d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
  e.title = d.toISOString();
});
"""


def page(title, body, refresh=0):
    meta = f'<meta http-equiv="refresh" content="{refresh}">' if refresh else ""
    return f"""<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">{meta}
<title>{esc(title)} · Astronet Atlas solver</title><style>{ADMIN_CSS}</style></head><body>
<header><h1><a href="/admin" style="color:#fff">Astronet Atlas solver</a></h1>
<span class="sub">version {VERSION} · {esc(solve_field_version_cached())}</span>
<span class="sub" style="margin-left:auto">{'<a href="' + esc(FORUM_URL) + '/app.php/atlas" target="_blank" rel="noopener">Astronet Atlas</a> · ' if FORUM_URL else ''}<a href="/admin/history.csv">History (CSV)</a></span></header>
<main>{body}</main><script>{ADMIN_JS}</script></body></html>"""


def solve_field_version_cached():
    return cached("sfver", 3600, solve_field_version)


def stats_window(rows, since):
    sel = [r for r in rows if (r.get("finished") or 0) >= since]
    ok = [r for r in sel if r.get("status") == "success"]
    times = sorted(r["finished"] - r["started"] for r in ok if r.get("started") and r.get("finished"))
    med = times[len(times) // 2] if times else None
    return len(ok), len(sel) - len(ok), med


def daily_chart(rows, days=14):
    """Solved (green) and failed (red) per day, newest on the right."""
    today = int(time.time() // 86400)
    counts = {d: [0, 0] for d in range(today - days + 1, today + 1)}
    for r in rows:
        if r.get("finished"):
            d = int(r["finished"] // 86400)
            if d in counts:
                counts[d][0 if r.get("status") == "success" else 1] += 1
    top = max([a + b for a, b in counts.values()] + [1])
    w, h, bw = 560, 130, 560 / days
    parts = []
    for i, (d, (ok, bad)) in enumerate(sorted(counts.items())):
        x = i * bw + 3
        hk, hb = ok / top * (h - 32), bad / top * (h - 32)
        parts.append(f'<rect x="{x:.1f}" y="{h - 14 - hk:.1f}" width="{bw - 6:.1f}" height="{hk:.1f}" fill="#3fa36b"><title>{ok} solved, {bad} failed</title></rect>')
        parts.append(f'<rect x="{x:.1f}" y="{h - 14 - hk - hb:.1f}" width="{bw - 6:.1f}" height="{hb:.1f}" fill="#c4493b"><title>{ok} solved, {bad} failed</title></rect>')
        if ok + bad:
            parts.append(f'<text x="{x + (bw - 6) / 2:.1f}" y="{h - 17 - hk - hb:.1f}" text-anchor="middle">{ok + bad}</text>')
        label = time.strftime("%d/%m", time.gmtime(d * 86400))
        parts.append(f'<text x="{x + (bw - 6) / 2:.1f}" y="{h - 2}" text-anchor="middle">{label}</text>')
    return f'<svg class="chart" viewBox="0 0 {w} {h}" width="100%" style="max-width:{w}px">{"".join(parts)}</svg>'


def card(job):
    st = job.get("status", "")
    img = f'<img loading="lazy" src="/admin/thumb/{job["id"]}" alt="">' if job_image(job) else '<span class="none">image not kept</span>'
    lines = []
    if st == "success" and job_cal(job):
        c = job["cal"]
        lines.append(f'{fmt_ra(c["ra"])} &nbsp;{fmt_dec(c["dec"])}')
        f = job.get("field")
        lines.append((f"{f[0]:.0f}′ × {f[1]:.0f}′ · " if f else "") + f'{c["pixscale"]:.2f}″/px')
        if job.get("objects"):
            lines.append('<span class="muted">' + esc(", ".join(job["objects"][:4])) + "</span>")
    if st in ("success", "failure") and job.get("started") and job.get("finished"):
        att = f' · attempt {job["attempt"]} (ds {job["downsample"]})' if job.get("attempt") else (f' · {job.get("attempts")} attempt(s)' if job.get("attempts") else "")
        lines.append(f'<span class="muted">{fmt_dur(job["finished"] - job["started"])}{att}</span>')
    if st == "solving":
        lines.append(f'<span class="warn">attempt {job.get("attempt_now", "?")} of {job.get("attempts", "?")} · '
                     f'{fmt_dur(time.time() - job.get("started", time.time()))}</span>')
    if job.get("error"):
        lines.append(f'<span class="bad">{esc(job["error"])}</span>')
    return f"""<div class="card"><a class="img" href="/admin/job/{job['id']}">{img}</a><div class="body">
<div><span class="badge b-{st}">{STATUS_LABEL.get(st, st)}</span><span class="muted">#{job['id']} · {t(job.get('finished') or job.get('created'))}</span></div>
<div class="name"><a href="/admin/job/{job['id']}" style="color:#fff">{esc(job.get('name') or job.get('file'))}</a></div>
<div>{'<br>'.join(lines)}</div></div></div>"""


def admin_dashboard(query):
    jobs = all_jobs()
    rows = read_history()
    now = time.time()
    show = query.get("show", ["all"])[0]
    pageno = max(1, int(query.get("page", ["1"])[0]) if query.get("page", ["1"])[0].isdigit() else 1)
    queued = sorted([j for j in jobs if j["status"] == "queued"], key=lambda j: int(j["id"]))
    solving = [j for j in jobs if j["status"] == "solving"]
    sysinfo = cached("sys", 20, system_info)
    idx = cached("idx", 600, index_files)

    # --- now
    if solving:
        j = solving[0]
        thumb = f'<img src="/admin/thumb/{j["id"]}" alt="">' if job_image(j) else ""
        now_html = f"""<div class="now">{thumb}<div><div class="big warn">Solving</div>
<a href="/admin/job/{j['id']}">#{j['id']} {esc(j.get('name'))}</a><br>
<span class="muted">attempt {j.get('attempt_now', '?')} of {j.get('attempts', '?')}, downsample {j.get('downsample_now', '?')} ·
running {fmt_dur(now - j.get('started', now))} · limit {CPULIMIT} s per image</span></div></div>"""
    else:
        now_html = '<div class="big ok">Idle</div><span class="muted">Waiting for the forum to send images.</span>'

    def window(label, since):
        ok, bad, med = stats_window(rows, since)
        rate = f"{ok / (ok + bad) * 100:.0f}%" if ok + bad else "–"
        return f"""<div class="box"><h3>{label}</h3><div class="big">{ok} <span class="ok" style="font-size:14px">solved</span></div>
<div>{bad} <span class="bad">failed</span> · success {rate}</div><div class="muted small">median solve time {fmt_dur(med) if med is not None else '–'}</div></div>"""

    load1 = sysinfo["load"][0]
    mem_used = 1 - sysinfo.get("mem_avail", 0) / max(1, sysinfo.get("mem_total", 1))
    disk_used = 1 - sysinfo["disk_free"] / max(1, sysinfo["disk_total"])
    body = f"""
<div class="grid">
  <div class="box wide">{now_html}</div>
  <div class="box"><h3>Queue</h3><div class="big">{len(queued)}</div><div class="muted">image(s) waiting on this server</div></div>
  <div class="box"><h3>Service</h3><div>running {fmt_dur(now - STARTED)}</div>
    <div class="muted small">server up {fmt_dur(sysinfo.get('uptime', 0))} · keeps jobs {KEEP_DAYS:g} days ·
    images {'kept' if KEEP_IMAGES else 'only failed ones kept'}</div></div>
</div>
<h2>Results</h2>
<div class="grid">{window('Last 24 hours', now - 86400)}{window('Last 7 days', now - 7 * 86400)}{window('All time', 0)}
  <div class="box wide"><h3>Per day (last 14 days)</h3>{daily_chart(rows)}</div>
</div>
<h2>Server</h2>
<div class="grid">
  <div class="box"><h3>CPU</h3><div class="big">{load1:.2f}</div><div class="muted small">load (1 / 5 / 15 min: {' / '.join(f'{x:.2f}' for x in sysinfo['load'])}) · {sysinfo['cpus']} core(s)</div>
    <div class="bar"><i style="width:{min(100, load1 / sysinfo['cpus'] * 100):.0f}%"></i></div></div>
  <div class="box"><h3>Memory</h3><div class="big">{fmt_bytes(sysinfo.get('mem_avail', 0))}</div><div class="muted small">free of {fmt_bytes(sysinfo.get('mem_total', 0))}{' · swap ' + fmt_bytes(sysinfo['swap_total'] - sysinfo['swap_free']) + ' used' if sysinfo.get('swap_total') else ' · no swap'}</div>
    <div class="bar"><i style="width:{mem_used * 100:.0f}%; background:{'#c4493b' if mem_used > .9 else '#4f8fd6'}"></i></div></div>
  <div class="box"><h3>Disk</h3><div class="big">{fmt_bytes(sysinfo['disk_free'])}</div><div class="muted small">free of {fmt_bytes(sysinfo['disk_total'])} · jobs use {fmt_bytes(sysinfo['jobs_bytes'])}</div>
    <div class="bar"><i style="width:{disk_used * 100:.0f}%; background:{'#c4493b' if disk_used > .9 else '#4f8fd6'}"></i></div></div>
  <div class="box"><h3>Index files</h3><div class="big">{idx['n']}</div><div class="muted small">{idx['gb']:.1f} GB{' · ' + esc(series_ranges(idx['series'])) if idx['series'] else ''}</div></div>
  <div class="box"><h3>Settings</h3><div class="small">CPU limit {CPULIMIT} s · downsample {esc(DOWNSAMPLE)} · helpers {'on' if helpers_ok else 'off'}<br>port {PORT} · max upload {MAX_UPLOAD // 1048576} MB</div></div>
</div>"""

    groups = {"all": jobs, "queued": queued, "solving": solving,
              "failure": [j for j in jobs if j["status"] == "failure"],
              "success": [j for j in jobs if j["status"] == "success"]}
    names = [("all", "All"), ("solving", "Solving"), ("queued", "Waiting"), ("failure", "Failed"), ("success", "Solved")]
    if show not in groups:
        show = "all"
    tabs = "".join(f'<a class="{"on" if k == show else ""}" href="/admin?show={k}">{label} ({len(groups[k])})</a>' for k, label in names)
    sel = groups[show]
    per = 60
    pages = max(1, (len(sel) + per - 1) // per)
    pageno = min(pageno, pages)
    cards = "".join(card(j) for j in sel[(pageno - 1) * per: pageno * per]) or '<p class="muted">Nothing here.</p>'
    pager = ""
    if pages > 1:
        pager = '<div class="pager">' + " ".join(
            f'<a href="/admin?show={show}&amp;page={n}" style="{"font-weight:700;color:#fff" if n == pageno else ""}">{n}</a>' for n in range(1, pages + 1)) + "</div>"
    body += f"""<h2>Images on the server <span class="muted small">(the last {KEEP_DAYS:g} days · newest first)</span></h2>
<nav class="tabs">{tabs}</nav><div class="cards">{cards}</div>{pager}
<p class="muted small">Images the forum hasn't sent yet are not listed here. See the status in the forum's ACP (Extensions › Astronet Atlas).
The page updates itself every minute.</p>"""
    return page("Status", body, refresh=60)


def admin_job(job_id):
    job = read_job(job_id)
    if not job:
        return None
    d = job_dir(job["id"])
    st = job["status"]
    img = ""
    if job_image(job):
        img = (f'<a href="/admin/image/{job["id"]}" target="_blank"><img class="main" src="/admin/thumb/{job["id"]}?size=big" alt=""></a>'
               f'<div class="small muted" style="margin-top:4px"><a href="/admin/image/{job["id"]}" target="_blank">Open the full image</a> · '
               f'{fmt_bytes(os.path.getsize(job_image(job)))}' + (f' · {image_size(job_image(job))[0]} × {image_size(job_image(job))[1]} px' if image_size(job_image(job)) else "") + "</div>")
    else:
        img = '<div class="box muted">The image is no longer on the server.</div>'
    kv = [("Status", f'<span class="badge b-{st}">{STATUS_LABEL.get(st, st)}</span>'),
          ("File name", esc(job.get("name"))), ("Received", t(job.get("created")))]
    if job.get("started"):
        kv.append(("Waited in queue", fmt_dur(job["started"] - job["created"])))
    if job.get("finished") and job.get("started"):
        kv.append(("Solve time", fmt_dur(job["finished"] - job["started"])))
    if job.get("attempt"):
        kv.append(("Solved on", f'attempt {job["attempt"]} of {job.get("attempts", "?")} (downsample {job.get("downsample")})'))
    elif job.get("attempts") and st == "failure":
        kv.append(("Attempts", str(job["attempts"])))
    if st == "solving":
        kv.append(("Now", f'attempt {job.get("attempt_now")} of {job.get("attempts")}, downsample {job.get("downsample_now")}, '
                          f'{fmt_dur(time.time() - job.get("attempt_started", time.time()))}'))
    cal = job_cal(job)
    if cal:
        kv += [("Centre", f'{fmt_ra(cal["ra"])} &nbsp; {fmt_dec(cal["dec"])} <span class="muted">({cal["ra"]:.4f}°, {cal["dec"]:+.4f}°)</span>'),
               ("Pixel scale", f'{cal["pixscale"]:.3f}″/px'),
               ("Field", (f'{job["field"][0]:.1f}′ × {job["field"][1]:.1f}′ · ' if job.get("field") else "") + f'radius {cal["radius"]:.2f}°'),
               ("Orientation", f'{cal["orientation"]:.1f}° E of N' + (" (mirrored)" if cal.get("parity", 1) > 0 else ""))]
        link = atlas_link(cal)
        if link:
            kv.append(("Atlas", link))
        kv.append(("Files", f'<a href="/wcs_file/{job["id"]}">WCS (FITS header)</a> · <a href="/api/jobs/{job["id"]}/calibration/">calibration</a> · '
                            f'<a href="/api/jobs/{job["id"]}/annotations/">annotations</a>'))
    if job.get("error"):
        kv.append(("Error", f'<span class="bad">{esc(job["error"])}</span>'))
    objects = ""
    try:
        with open(os.path.join(d, "annotations.json")) as f:
            ann = json.load(f)["annotations"]
        if ann:
            objects = '<h2>Objects in the field</h2><div class="chips">' + "".join(
                f'<span>{esc(" = ".join(a["names"][:3]))}</span>' for a in ann) + "</div>"
    except (OSError, ValueError, KeyError):
        pass
    try:
        with open(os.path.join(d, "solve.log"), errors="replace") as f:
            logtxt = f.read()
    except OSError:
        logtxt = ""
    logblock = f'<h2>solve-field log</h2><pre>{esc(logtxt[-60000:])}</pre>' if logtxt else ""
    table = "".join(f"<tr><td>{k}</td><td>{v}</td></tr>" for k, v in kv)
    body = f"""<p><a href="/admin">← back</a></p><h2 style="margin-top:0">#{job['id']} {esc(job.get('name'))}</h2>
<div class="detail"><div>{img}</div><div><div class="box"><table class="kv">{table}</table></div>{objects}</div></div>{logblock}"""
    return page(f"#{job['id']}", body, refresh=15 if st in ("queued", "solving") else 0)


def history_csv():
    out = io.StringIO()
    w = csv.writer(out)
    w.writerow(["id", "name", "status", "received_utc", "started_utc", "finished_utc", "solve_seconds",
                "attempt", "downsample", "ra", "dec", "pixscale", "objects", "error"])
    iso = lambda ts: time.strftime("%Y-%m-%d %H:%M:%S", time.gmtime(ts)) if ts else ""   # noqa: E731
    for r in read_history():
        w.writerow([r.get("id"), r.get("name"), r.get("status"), iso(r.get("created")), iso(r.get("started")),
                    iso(r.get("finished")),
                    round(r["finished"] - r["started"]) if r.get("finished") and r.get("started") else "",
                    r.get("attempt") or "", r.get("downsample") or "", r.get("ra") or "", r.get("dec") or "",
                    r.get("pixscale") or "", "; ".join(r.get("objects") or []), r.get("error") or ""])
    return out.getvalue().encode("utf-8-sig")


admin_failures = {}
admin_failures_lock = threading.Lock()


def admin_allowed(handler):
    """HTTP basic auth (user admin). Blocks an address for 15 minutes after 10 wrong passwords."""
    import base64
    ip = handler.client_address[0]
    now = time.time()
    with admin_failures_lock:
        recent = [x for x in admin_failures.get(ip, []) if x > now - 900]
        admin_failures[ip] = recent
        if len(recent) >= 10:
            return "blocked"
    auth = handler.headers.get("Authorization", "")
    if auth.startswith("Basic "):
        try:
            user, _, pw = base64.b64decode(auth[6:]).decode("utf-8", "replace").partition(":")
        except ValueError:
            user, pw = "", ""
        if user == "admin" and hmac.compare_digest(pw.encode(), ADMIN_PASSWORD.encode()):
            return "ok"
        with admin_failures_lock:
            admin_failures.setdefault(ip, []).append(now)
        log(f"{ip} admin login refused")
    return "ask"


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

        if path == "/admin" or path.startswith("/admin/"):
            return self.admin(path)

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

    # ---------------------------------------------------------- admin

    def send_bytes(self, body, ctype, code=200, extra=None):
        self.send_response(code)
        self.send_header("Content-Type", ctype)
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Cache-Control", "private, no-store" if ctype.startswith("text/html") else "private, max-age=3600")
        self.send_header("X-Frame-Options", "DENY")
        self.send_header("Referrer-Policy", "no-referrer")
        for k, v in (extra or {}).items():
            self.send_header(k, v)
        self.end_headers()
        self.wfile.write(body)

    def admin(self, path):
        if not ADMIN_PASSWORD:
            return self.send_bytes(b"The admin page is off. Set ATLAS_ADMIN_PASSWORD in /etc/atlas-solver.env "
                                   b"and restart the service.\n", "text/plain; charset=utf-8", 404)
        state = admin_allowed(self)
        if state == "blocked":
            return self.send_bytes(b"Too many wrong passwords. Try again in 15 minutes.\n", "text/plain; charset=utf-8", 429)
        if state != "ok":
            return self.send_bytes(b"Log in with user admin and the password from /etc/atlas-solver.env\n",
                                   "text/plain; charset=utf-8", 401,
                                   {"WWW-Authenticate": 'Basic realm="Astronet Atlas solver", charset="UTF-8"'})
        query = urllib.parse.parse_qs(urllib.parse.urlparse(self.path).query)
        if path == "/admin":
            return self.send_bytes(admin_dashboard(query).encode(), "text/html; charset=utf-8")
        if path == "/admin/history.csv":
            return self.send_bytes(history_csv(), "text/csv; charset=utf-8",
                                   extra={"Content-Disposition": 'attachment; filename="atlas-solver-history.csv"'})
        m = re.fullmatch(r"/admin/job/(\d+)", path)
        if m:
            html_page = admin_job(m.group(1))
            if html_page is None:
                return self.send_bytes(b"No such job (finished jobs are deleted after a while).\n", "text/plain; charset=utf-8", 404)
            return self.send_bytes(html_page.encode(), "text/html; charset=utf-8")
        m = re.fullmatch(r"/admin/(image|thumb)/(\d+)", path)
        if m:
            job = read_job(m.group(2))
            src = job_image(job) if job else None
            if not src:
                return self.send_bytes(b"no image", "text/plain", 404)
            if m.group(1) == "thumb" and query.get("size", [""])[0] != "big":
                src = thumbnail(job) or src
            ctype = "image/png" if src.lower().endswith(".png") else "image/jpeg"
            with open(src, "rb") as f:
                return self.send_bytes(f.read(), ctype)
        return self.send_bytes(b"not found", "text/plain", 404)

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
    seed_history()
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
    log(f"Astronet Atlas solver {VERSION} listening on {BIND}:{PORT}, {work_queue.qsize()} job(s) queued"
        + (", admin page at /admin" if ADMIN_PASSWORD else ", admin page off (no ATLAS_ADMIN_PASSWORD)"))
    server.serve_forever()


if __name__ == "__main__":
    main()
