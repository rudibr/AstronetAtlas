#!/usr/bin/env bash
# install-solver.sh
# Installs the Astronet Atlas solver API on a server that already has astrometry.net
# (solve-field + index files), e.g. one set up with setup-astrometry-vps.sh.
#
# Usage (as root, in the folder that holds atlas_solver_api.py and atlas-solver.service):
#   bash install-solver.sh            # port 8080
#   PORT=80 bash install-solver.sh    # port 80 (use this if your forum's web host
#                                     # only allows outgoing connections on ports 80/443)
#
# Running it again updates the program and keeps the existing API key.

set -euo pipefail

PORT="${PORT:-}"            # tom = behold den nuværende port (eller 8080 ved første installation)
HERE="$(cd "$(dirname "$0")" && pwd)"
ENV_FILE=/etc/atlas-solver.env

log() { echo -e "\n\033[1;32m==> $*\033[0m"; }

if [[ $EUID -ne 0 ]]; then
  echo "Run this script as root (or with sudo)." >&2
  exit 1
fi
for f in atlas_solver_api.py atlas-solver.service; do
  if [[ ! -f "$HERE/$f" ]]; then
    echo "Missing $f next to this script." >&2
    exit 1
  fi
done
if ! command -v solve-field >/dev/null; then
  echo "solve-field not found. Install astrometry.net first." >&2
  exit 1
fi

log "Creating service user 'atlas'"
if ! id atlas &>/dev/null; then
  useradd --system --home-dir /var/lib/atlas-solver --shell /usr/sbin/nologin atlas
fi
install -d -o atlas -g atlas -m 750 /var/lib/atlas-solver

log "Installing program to /opt/atlas-solver"
install -d -m 755 /opt/atlas-solver
install -m 644 "$HERE/atlas_solver_api.py" /opt/atlas-solver/atlas_solver_api.py
install -m 644 "$HERE/atlas-solver.service" /etc/systemd/system/atlas-solver.service

OLD_PORT=""
if [[ -f "$ENV_FILE" ]]; then
  OLD_PORT="$(grep '^ATLAS_PORT=' "$ENV_FILE" | cut -d= -f2- || true)"
fi
PORT="${PORT:-${OLD_PORT:-8080}}"

if [[ -f "$ENV_FILE" ]] && grep -q '^ATLAS_API_KEY=' "$ENV_FILE"; then
  log "Keeping existing API key in $ENV_FILE"
  sed -i "s/^ATLAS_PORT=.*/ATLAS_PORT=$PORT/" "$ENV_FILE"
  grep -q '^ATLAS_PORT=' "$ENV_FILE" || echo "ATLAS_PORT=$PORT" >> "$ENV_FILE"
else
  log "Creating API key in $ENV_FILE"
  umask 077
  cat > "$ENV_FILE" <<EOF
# Astronet Atlas solver API settings
ATLAS_API_KEY=$(openssl rand -hex 24)
ATLAS_PORT=$PORT
# ATLAS_CPULIMIT=180
# ATLAS_DOWNSAMPLE=2
# ATLAS_KEEP_DAYS=7
EOF
  umask 022
fi
if ! grep -q '^ATLAS_ADMIN_PASSWORD=' "$ENV_FILE"; then
  log "Creating a password for the admin page (/admin)"
  echo "ATLAS_ADMIN_PASSWORD=$(openssl rand -base64 18 | tr -dc 'A-Za-z0-9' | head -c 16)" >> "$ENV_FILE"
fi
if ! grep -q '^ATLAS_FORUM_URL=' "$ENV_FILE"; then
  echo "ATLAS_FORUM_URL=${FORUM_URL:-https://www.astronet.dk/forum}" >> "$ENV_FILE"
fi
chmod 600 "$ENV_FILE"

log "Installing Pillow (thumbnails on the admin page)"
if ! python3 -c "import PIL" 2>/dev/null; then
  (apt-get install -y -qq python3-pil >/dev/null 2>&1 && echo "python3-pil installed") \
    || echo "Could not install python3-pil - the admin page will show full-size images instead."
else
  echo "Already installed"
fi

log "Opening port $PORT in the firewall (ufw)"
if command -v ufw >/dev/null; then
  ufw allow "$PORT/tcp" >/dev/null
  if [[ -n "$OLD_PORT" && "$OLD_PORT" != "$PORT" ]]; then
    echo "Closing the old port $OLD_PORT"
    ufw delete allow "$OLD_PORT/tcp" >/dev/null 2>&1 || true
  fi
  ufw status | grep -E "^$PORT/tcp" || true
else
  echo "ufw not installed - open port $PORT/tcp in your firewall yourself."
fi

log "Starting the service"
systemctl daemon-reload
systemctl enable atlas-solver >/dev/null 2>&1
systemctl restart atlas-solver

for _ in $(seq 1 20); do
  if curl -fsS "http://127.0.0.1:$PORT/" >/dev/null 2>&1; then break; fi
  sleep 1
done

IP="$(curl -fsS -4 https://api.ipify.org 2>/dev/null || hostname -I | awk '{print $1}')"
KEY="$(grep '^ATLAS_API_KEY=' "$ENV_FILE" | cut -d= -f2-)"
ADMIN_PW="$(grep '^ATLAS_ADMIN_PASSWORD=' "$ENV_FILE" | cut -d= -f2-)"

if curl -fsS "http://127.0.0.1:$PORT/" >/dev/null 2>&1; then
  log "Done! The solver API is running."
else
  echo -e "\n\033[1;31mThe service did not answer. See: journalctl -u atlas-solver -n 50\033[0m"
  exit 1
fi

cat <<EOF

Enter these two values in phpBB under
ACP > Extensions > Astronet Atlas > Settings:

  Solver server:  http://$IP$([[ "$PORT" == "80" ]] || echo ":$PORT")
  API key:        $KEY

Then click Submit and Run now.

Admin page (status, statistics and the images):
  Address:   http://$IP$([[ "$PORT" == "80" ]] || echo ":$PORT")/admin
  User:      admin
  Password:  $ADMIN_PW

If your hosting provider has its own firewall (Hostinger: hPanel > VPS > Firewall),
allow incoming TCP port $PORT there as well.

Useful commands:
  Follow the log:   journalctl -u atlas-solver -f
  Restart:          systemctl restart atlas-solver
  Show the key:     grep ATLAS_API_KEY $ENV_FILE
  Admin password:   grep ATLAS_ADMIN_PASSWORD $ENV_FILE
EOF
