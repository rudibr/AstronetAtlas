# Astronet Atlas – solver API for your own server

A small web service that lets the Astronet Atlas extension use **your own astrometry.net server**
instead of nova.astrometry.net. It answers the same requests as nova, runs `solve-field` on each
image, and finds the deep-sky objects in the field from the free
[OpenNGC](https://github.com/mattiaverga/OpenNGC) catalogue.

- A single Python file that uses only the standard library, so nothing extra needs to be installed.
- Protected by an API key that you enter in the phpBB ACP.
- One image is solved at a time, and the queue survives restarts.
- Each image gets up to two attempts with different settings: some images only solve at full
  resolution, others only when scaled down.
- Solved images are deleted right away. Images that could not be solved are kept for 7 days for
  troubleshooting (`/var/lib/atlas-solver/jobs/<number>/`), then deleted with the rest of the job.

## Requirements

- Ubuntu/Debian with astrometry.net (`solve-field`) and index files installed, for example with
  `setup-astrometry-vps.sh`.
- Python 3.8 or newer (already on Ubuntu).
- A free TCP port, 8080 by default, that the forum's web host can reach.

## Installation (about 5 minutes)

In the examples, `203.0.113.10` stands for your server's IP address.

### 1. Copy the files to the server

From your own computer, in the folder that holds the three files from `solver/`:

```bash
scp atlas_solver_api.py atlas-solver.service install-solver.sh root@203.0.113.10:/root/
```

(Or, if the GitHub repository is public, run this on the server:
`git clone https://github.com/rudibr/AstronetAtlas.git && cd AstronetAtlas/solver`)

### 2. Run the install script on the server

```bash
ssh root@203.0.113.10
cd /root
bash install-solver.sh
```

> **Tip:** Many web hosts only allow outgoing connections on ports 80 and 443. If the forum gets
> `Connection timeout` although the solver works in your browser, install on port 80 instead:
> `PORT=80 bash install-solver.sh`. The solver server is then `http://203.0.113.10`, without a port.

The script:
- creates the system user `atlas` and the working folder `/var/lib/atlas-solver`
- installs the program in `/opt/atlas-solver` and the service `atlas-solver`
- creates a random API key in `/etc/atlas-solver.env`, readable only by root
- opens port 8080 in `ufw`
- starts the service and checks that it answers

At the end it prints the two values you need:

```
  Solver server:  http://203.0.113.10:8080
  API key:        3f9c...e1
```

### 3. Open the port at Hostinger as well

If the VPS firewall in **hPanel › VPS › Firewall** is switched on, add a rule that allows
**incoming TCP on port 8080**. Without it, the forum can't reach the server, and you'll see
`Connection timeout` in the ACP log.

Check from your own computer: opening `http://203.0.113.10:8080/` in a browser should show
*Astronet Atlas solver 0.1.0 is running.*

### 4. Set up the extension in phpBB

**ACP › Extensions › Astronet Atlas › Settings:**

| Field | Value |
|---|---|
| Solver server | `http://203.0.113.10:8080` |
| API key | the key from step 2 |
| Enable plate solving | Yes |

Click **Submit**, then **Run now**. The log should show `sent to the solver`, and after the next
run `solved (RA …, Dec …)`.

## Everyday use

```bash
journalctl -u atlas-solver -f          # follow the log
systemctl restart atlas-solver         # restart
systemctl status atlas-solver          # status
grep ATLAS_API_KEY /etc/atlas-solver.env   # show the key
```

New API key: delete the `ATLAS_API_KEY` line from `/etc/atlas-solver.env`, run
`bash install-solver.sh` again, and enter the new key in the ACP.

Update: copy the new files to the server (or `git pull`) and run `bash install-solver.sh` again. The key
and the port are kept.

## Admin page

Open `http://<server>/admin` in a browser and log in as **admin** with the password from
`grep ATLAS_ADMIN_PASSWORD /etc/atlas-solver.env` (the installer creates it). The page shows:

- what is being solved right now (image, attempt, running time) and the queue
- solved and failed images for the last 24 hours, 7 days and all time, success rate, median solve time and a chart per day
- CPU load, memory, disk space and index files
- every image on the server (the last `ATLAS_KEEP_DAYS` days) with a thumbnail, filtered by status;
  click one to see the full image, position, field, objects and solve-field's log
- `History (CSV)`: every image the solver has finished, also after the job is deleted

The page uses plain HTTP like the API, so use a password you don't use anywhere else. After 10 wrong
passwords an address is blocked for 15 minutes. For an encrypted connection, use an SSH tunnel
(`ssh -L 8091:127.0.0.1:80 root@<server>`, then open `http://127.0.0.1:8091/admin`).

## Settings

Set in `/etc/atlas-solver.env`, then `systemctl restart atlas-solver`:

| Variable | Default | Meaning |
|---|---|---|
| `ATLAS_API_KEY` | (generated) | The key the extension logs in with |
| `ATLAS_PORT` | `8080` | Port |
| `ATLAS_CPULIMIT` | `180` | Max seconds per image in total, split over two attempts |
| `ATLAS_ADMIN_PASSWORD` | (generated) | Password for `/admin` (user `admin`). Empty: no admin page |
| `ATLAS_KEEP_IMAGES` | `on` | Keep solved images until the job is deleted, so the admin page can show them (`off`: only failed ones) |
| `ATLAS_FORUM_URL` | `https://www.astronet.dk/forum` | Used for the "Show in Astronet Atlas" links |
| `ATLAS_DOWNSAMPLE` | `auto` | `auto`: images up to 1600 px are tried at full size first, then halved; larger ones the other way round. Or a fixed number (1, 2, 4) for a single attempt |
| `ATLAS_HELPERS` | `auto` | solve-field's helper steps (uniformize, removelines). `auto` turns them off by itself if they fail on the server |
| `ATLAS_SOLVE_ARGS` | | Extra `solve-field` arguments, e.g. `--scale-units arcsecperpix --scale-low 0.5 --scale-high 10` |
| `ATLAS_MAX_UPLOAD` | `25` | Max image size in MB |
| `ATLAS_KEEP_DAYS` | `7` | Delete finished jobs after this many days |

## Index files and narrow fields

Index files 4107–4119 and 4208–4219 cover fields wider than about 0.5°. Deep-sky images taken at
long focal lengths (galaxy close-ups with fields of 10–30′) also need **4200–4207**. They are large
(tens of GB), so check the disk space first. If many images come back as "Could not be solved" in
the ACP, this is usually why.

If the server runs out of memory, remove the line `inparallel` from `/etc/astrometry.cfg`. The index
files are then read one at a time, which is slower but uses much less RAM.

## HTTPS (optional)

Over `http://`, images and the API key travel unencrypted. For HTTPS, point a subdomain (e.g.
`solver.astronet.dk`) at the server and put it behind Caddy or nginx with Let's Encrypt, with a
reverse proxy to `127.0.0.1:8080`. Then set `ATLAS_BIND=127.0.0.1`, close port 8080 in the
firewall, and use `https://solver.astronet.dk` as the solver server in the ACP.

## Troubleshooting

| In the ACP log | Cause |
|---|---|
| `Connection timeout` | The port is closed in `ufw` or the Hostinger firewall, or the service isn't running (`systemctl status atlas-solver`). If the solver works in your browser but not from the forum, the forum's web host probably blocks the port: use `PORT=80 bash install-solver.sh`. |
| `bad apikey` | The key in the ACP doesn't match `/etc/atlas-solver.env`. |
| Many "Could not be solved" | Missing index files for narrow fields (see above). |

## Licence

GNU GPL v2. Object data: OpenNGC by Mattia Verga, CC BY-SA 4.0, downloaded automatically
the first time the service starts.
