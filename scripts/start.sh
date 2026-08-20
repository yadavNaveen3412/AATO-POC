#!/usr/bin/env bash
#
# AATO POC — start the backend and the frontend together.
#
#   bash scripts/start.sh                    → api  http://127.0.0.1:8001
#                                              app  http://localhost:5174
#   bash scripts/start.sh --port 9001
#   bash scripts/start.sh --no-frontend
#
#   bash scripts/start.sh --lan              → reachable from other machines
#   bash scripts/start.sh --lan 192.168.1.50   on the same network
#
# --lan binds both servers to every interface and re-points the URLs at this
# machine's address. Nothing on disk changes: the values are exported for the
# run only, which works because Laravel's dotenv is immutable and will not
# overwrite a variable the environment already set.
#
# Only MariaDB is containerised. Bring it up first:  docker compose up -d
#
# Ctrl-C stops whatever this started.
#
set -Eeuo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKEND="$ROOT/backend"
FRONTEND="$ROOT/frontend"
ENV_FILE="$BACKEND/.env"

HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8001}"
FRONTEND_PORT="${FRONTEND_PORT:-5174}"
WITH_FRONTEND=1
LAN=0
LAN_IP=""

if [[ -t 1 ]]; then
  B=$'\033[1m'; DIM=$'\033[2m'; R=$'\033[31m'; G=$'\033[32m'; C=$'\033[36m'; X=$'\033[0m'
else
  B=""; DIM=""; R=""; G=""; C=""; X=""
fi

step() { printf '\n%s==>%s %s%s%s\n' "$C" "$X" "$B" "$*" "$X"; }
ok()   { printf '    %s✓%s %s\n' "$G" "$X" "$*"; }
skip() { printf '    %s·%s %s\n' "$DIM" "$X" "$*"; }
die()  { printf '\n%serror:%s %s\n\n' "$R" "$X" "$*" >&2; exit 1; }

while [[ $# -gt 0 ]]; do
  case "$1" in
    --port)          PORT="${2:?--port needs a value}"; shift ;;
    --host)          HOST="${2:?--host needs a value}"; shift ;;
    --frontend-port) FRONTEND_PORT="${2:?--frontend-port needs a value}"; shift ;;
    --no-frontend)   WITH_FRONTEND=0 ;;
    --lan)
      LAN=1
      # Optional address: --lan on its own works it out, --lan <ip> pins it.
      if [[ -n "${2:-}" && "$2" != -* ]]; then LAN_IP="$2"; shift; fi
      ;;
    -h|--help)       sed -n '2,20p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
    *)               die "unknown option: $1  (try --help)" ;;
  esac
  shift
done

# ================================================================== network

# Everything the app hands out — the API base the SPA calls, the CORS origin
# the backend allows, and the cmi5 endpoint the published course is told to
# report to — is derived from APP_URL and FRONTEND_URL. On localhost those are
# fine. From another machine they are all wrong in the same way: they name
# "localhost", which the visiting browser resolves to itself.
#
# The cmi5 ones are the ones that fail silently. A learner on another machine
# would launch a course whose statements are POSTed to their own computer, and
# the attempt would simply stay empty.
#
# Exported rather than written to .env, because Laravel builds its environment
# with an immutable repository — a variable already present in the environment
# is not overwritten by the file. So this run is re-pointed and nothing on disk
# changes.
if (( LAN )); then
  LAN_IP="${LAN_IP:-$(lan_address)}"

  [[ -n "$LAN_IP" ]] || die "could not work out this machine's address on the network.
     Pass it:  bash scripts/start.sh --lan 192.168.1.50"

  HOST="0.0.0.0"

  export APP_URL="http://${LAN_IP}:${PORT}"
  export FRONTEND_URL="http://${LAN_IP}:${FRONTEND_PORT}"
  export VITE_API_URL="http://${LAN_IP}:${PORT}/api"

  # Sanctum decides session-cookie auth by origin. This app authenticates with
  # a bearer token, so it works either way, but listing the address keeps the
  # two routes behaving the same from both machines.
  export SANCTUM_STATEFUL_DOMAINS="${LAN_IP}:${FRONTEND_PORT},${LAN_IP}:${PORT},localhost:${FRONTEND_PORT},127.0.0.1:${FRONTEND_PORT}"
fi

# Adds backend/php/aato.ini to PHP's scan path without replacing the host's own
# php.ini or its extension config. It carries the upload limits — PHP's built-in
# 2M default rejects every real Articulate package before the app sees it.
#
# The leading colon keeps the compiled-in scan directory. `artisan serve` spawns
# the built-in server as a child process, which inherits this.
export PHP_INI_SCAN_DIR=":$BACKEND/php"

# Read one key out of backend/.env. Deliberately not an INI parser — .env is not
# INI, and a value containing brackets or a '#' comment makes parse_ini_file()
# return false, which turns into a blank username and an access-denied error
# that looks like a database problem and isn't.
env_get() {
  sed -n "s/^$1=//p" "$ENV_FILE" | head -1 | sed 's/^"\(.*\)"$/\1/'
}

port_busy() {
  (echo > "/dev/tcp/${1}/${2}") >/dev/null 2>&1
}

# This machine's address on the network the other computers are on.
#
# Asking the routing table which source address outbound traffic would leave
# from, rather than taking the first line of `hostname -I`. On a machine
# running Docker that list also carries bridge addresses — 172.17.0.1 and
# friends — and their order is not guaranteed, so "the first one" is a coin
# toss that hands out an address nothing else on the network can reach.
#
# Nothing is actually sent: `ip route get` only consults the routing table.
lan_address() {
  local ip

  ip="$(ip route get 1.1.1.1 2>/dev/null | grep -oP 'src \K[\d.]+' | head -1)"

  if [[ -z "$ip" ]]; then
    # No iproute2. Fall back to the address list, skipping the ranges that are
    # never the answer: Docker bridges and link-local autoconfiguration.
    ip="$(hostname -I 2>/dev/null | tr ' ' '\n' \
      | grep -vE '^(127\.|169\.254\.|172\.1[6-9]\.|172\.2[0-9]\.|172\.3[01]\.)' \
      | head -1)"
  fi

  printf '%s' "$ip"
}

# ================================================================== preflight

step "Preflight"

command -v php  >/dev/null || die "php is not installed. The backend runs on the host now — only MariaDB is containerised."
command -v node >/dev/null || die "node is not installed."

PHP_VERSION="$(php -r 'echo PHP_VERSION;')"
php -r 'exit(version_compare(PHP_VERSION, "8.3", ">=") ? 0 : 1);' \
  || die "php ${PHP_VERSION} is too old — composer.json requires ^8.3."

for ext in pdo_mysql zip; do
  php -m | grep -qx "$ext" || die "the php-${ext} extension is missing. Ingesting a package needs zip; the database needs pdo_mysql."
done
ok "php ${PHP_VERSION} with pdo_mysql and zip, node $(node -v)"

[[ -s "$ENV_FILE" ]] || die "backend/.env is missing or empty."
grep -qE '^APP_KEY=.+' "$ENV_FILE" || die "APP_KEY is blank in backend/.env — the app cannot boot.
     Run:  cd backend && php artisan key:generate"

[[ -f "$BACKEND/artisan" ]] || die "backend/artisan is missing."

if [[ ! -d "$BACKEND/vendor" ]]; then
  command -v composer >/dev/null || die "backend/vendor is missing and composer is not installed."
  step "Installing PHP dependencies"
  (cd "$BACKEND" && composer install)
fi
ok "env, skeleton, dependencies"

# 0.0.0.0 is a bind address, not somewhere to connect to; probe the loopback.
PROBE_HOST="$HOST"
[[ "$PROBE_HOST" == "0.0.0.0" ]] && PROBE_HOST="127.0.0.1"

if port_busy "$PROBE_HOST" "$PORT"; then
  die "something is already listening on ${HOST}:${PORT}.
     Try:  bash scripts/start.sh --port $((PORT + 1))"
fi

if (( WITH_FRONTEND )) && port_busy 127.0.0.1 "$FRONTEND_PORT"; then
  die "something is already listening on 127.0.0.1:${FRONTEND_PORT}.
     The port is pinned — it is registered in config/cors.php and FRONTEND_URL,
     so Vite must not drift to another one."
fi

cd "$BACKEND"

# ================================================================== database

DB_HOST="$(env_get DB_HOST)";   DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="$(env_get DB_PORT)";   DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="$(env_get DB_DATABASE)"
DB_USERNAME="$(env_get DB_USERNAME)"
DB_PASSWORD="$(env_get DB_PASSWORD)"

[[ -n "$DB_DATABASE" && -n "$DB_USERNAME" ]] \
  || die "DB_DATABASE or DB_USERNAME is empty in backend/.env."

php -r '
    $dsn = sprintf("mysql:host=%s;port=%s;dbname=%s", $argv[1], $argv[2], $argv[3]);
    try { new PDO($dsn, $argv[4], $argv[5] ?? ""); }
    catch (Throwable $e) { fwrite(STDERR, "    " . $e->getMessage() . "\n"); exit(1); }
' "$DB_HOST" "$DB_PORT" "$DB_DATABASE" "$DB_USERNAME" "$DB_PASSWORD" \
  || die "cannot reach '${DB_DATABASE}' as '${DB_USERNAME}' on ${DB_HOST}:${DB_PORT}.

     The database is the one thing still in Docker.
     Run:  docker compose up -d    (then wait for it to become healthy)"
ok "database '${DB_DATABASE}' reachable on ${DB_HOST}:${DB_PORT}"

php artisan migrate:status >/dev/null 2>&1 \
  || die "the database has no schema — migrations never ran.
     Run:  cd backend && php artisan migrate --seed"
ok "schema present"

# The public disk serves unzipped course packages; without the symlink every
# launch URL 404s and the failure looks like a broken package.
if [[ ! -e "$BACKEND/public/storage" ]]; then
  php artisan storage:link --quiet
  ok "storage symlink created"
fi

# Stale caches survive a pull and produce baffling errors. Clearing is cheap.
php artisan config:clear --quiet
php artisan route:clear  --quiet
php artisan view:clear   --quiet
ok "caches cleared"

# ================================================================== frontend

PIDS=()

cleanup() {
  trap - INT TERM EXIT
  for pid in "${PIDS[@]:-}"; do
    [[ -n "$pid" ]] && kill "$pid" 2>/dev/null || true
  done
  printf '\n%sstopped.%s\n' "$DIM" "$X"
}
trap cleanup INT TERM EXIT

if (( WITH_FRONTEND )); then
  step "Frontend"

  if [[ -f "$FRONTEND/package.json" ]]; then
    [[ -d "$FRONTEND/node_modules" ]] || (cd "$FRONTEND" && npm install)
    # Vite listens on localhost only unless told otherwise, which is the
    # right default — this opens it up only when --lan asked for it.
    VITE_ARGS=(--port "$FRONTEND_PORT")
    (( LAN )) && VITE_ARGS+=(--host 0.0.0.0)

    (cd "$FRONTEND" && npm run dev -- "${VITE_ARGS[@]}") &
    PIDS+=("$!")
    ok "vite starting on ${FRONTEND_PORT}"
  else
    skip "frontend/package.json not found"
  fi
fi

# ===================================================================== serve

step "Backend"

if (( LAN )); then
cat <<INFO

    ${B}Open this on the other machine:${X}

        ${B}app${X}  http://${LAN_IP}:${FRONTEND_PORT}
        ${B}api${X}  http://${LAN_IP}:${PORT}/api

    ${DIM}Both servers are listening on every interface. Course packages are
    handed out with ${LAN_IP} in their launch and reporting URLs, so an
    attempt started on another machine records against this one.${X}

    ${DIM}If it does not connect, the firewall on this machine is the usual
    reason:  sudo ufw allow ${PORT}/tcp && sudo ufw allow ${FRONTEND_PORT}/tcp${X}

INFO
else
cat <<INFO

    ${B}api${X}  http://${HOST}:${PORT}/api
    ${B}app${X}  http://localhost:${FRONTEND_PORT}

    ${DIM}Local only. For other machines on this network: --lan${X}

    ${DIM}admin@test.com / instructor@test.com / examiner@test.com — 123456789${X}
    ${DIM}Request log: backend/storage/logs/laravel.log${X}

    ${DIM}Ctrl-C to stop both.${X}

INFO
fi

php artisan serve --host="$HOST" --port="$PORT" --ansi
