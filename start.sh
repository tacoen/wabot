#!/usr/bin/env bash
# ═══════════════════════════════════════════════════════════
#  WA Bot — Start Script
#  Starts: Node.js bot (port 3001) + PHP dashboard (port 8080)
#  OS: Ubuntu/Debian
#  Usage: bash start.sh
# ═══════════════════════════════════════════════════════════

set -e

# ── Colors ─────────────────────────────────────────────────
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
CYAN='\033[0;36m'
BOLD='\033[1m'
RESET='\033[0m'

# ── Resolve project root (where this script lives) ─────────
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BOT_DIR="$SCRIPT_DIR/bot"
WEB_DIR="$SCRIPT_DIR/web"
LOG_DIR="$SCRIPT_DIR/logs"
BOT_LOG="$LOG_DIR/bot.log"
PHP_LOG="$LOG_DIR/php.log"
BOT_PID_FILE="$SCRIPT_DIR/.bot.pid"
PHP_PID_FILE="$SCRIPT_DIR/.php.pid"

# ── Read .env for ports (with fallbacks) ───────────────────
ENV_FILE="$SCRIPT_DIR/.env"
BOT_PORT=3001
PHP_PORT=8080
if [[ -f "$ENV_FILE" ]]; then
    _port=$(grep -E '^BOT_API_PORT=' "$ENV_FILE" | cut -d= -f2 | tr -d ' \r')
    [[ -n "$_port" ]] && BOT_PORT="$_port"
fi

# ── Helpers ────────────────────────────────────────────────
info()    { echo -e "${CYAN}[INFO]${RESET}  $*"; }
ok()      { echo -e "${GREEN}[OK]${RESET}    $*"; }
warn()    { echo -e "${YELLOW}[WARN]${RESET}  $*"; }
die()     { echo -e "${RED}[ERROR]${RESET} $*" >&2; exit 1; }

is_running() {
    local pid_file="$1"
    [[ -f "$pid_file" ]] && kill -0 "$(cat "$pid_file")" 2>/dev/null
}

stop_pid() {
    local pid_file="$1" label="$2"
    if is_running "$pid_file"; then
        kill "$(cat "$pid_file")" 2>/dev/null && ok "Stopped $label"
        rm -f "$pid_file"
    fi
}

cleanup() {
    echo ""
    info "Shutting down..."
    stop_pid "$BOT_PID_FILE" "Node.js bot"
    stop_pid "$PHP_PID_FILE" "PHP server"
    info "Logs saved → $LOG_DIR"
    exit 0
}
trap cleanup SIGINT SIGTERM

# ── Pre-flight checks ──────────────────────────────────────
echo ""
echo -e "${BOLD}╔══════════════════════════════════════╗${RESET}"
echo -e "${BOLD}║       💬  WA Bot — Starting up       ║${RESET}"
echo -e "${BOLD}╚══════════════════════════════════════╝${RESET}"
echo ""

info "Checking dependencies..."

command -v node  >/dev/null 2>&1 || die "node not found. Install: sudo apt install nodejs"
command -v npm   >/dev/null 2>&1 || die "npm not found. Install: sudo apt install npm"
command -v php   >/dev/null 2>&1 || die "php not found. Install: sudo apt install php"

NODE_VER=$(node -v)
PHP_VER=$(php -r 'echo PHP_VERSION;')
ok "node $NODE_VER"
ok "php $PHP_VER"

# ── Check .env ─────────────────────────────────────────────
if [[ ! -f "$ENV_FILE" ]]; then
    if [[ -f "$SCRIPT_DIR/.env.example" ]]; then
        warn ".env not found — copying from .env.example"
        cp "$SCRIPT_DIR/.env.example" "$ENV_FILE"
        warn "Edit $ENV_FILE and re-run this script."
        exit 1
    else
        die ".env not found and no .env.example to copy from."
    fi
fi
ok ".env found"

# ── Check node_modules ─────────────────────────────────────
if [[ ! -d "$SCRIPT_DIR/node_modules" ]]; then
    info "node_modules not found — running npm install..."
    cd "$SCRIPT_DIR" && npm install
    ok "npm install complete"
fi

# ── Check directories ──────────────────────────────────────
[[ -d "$BOT_DIR" ]] || die "bot/ directory not found at $BOT_DIR"
[[ -d "$WEB_DIR" ]] || die "web/ directory not found at $WEB_DIR"
mkdir -p "$LOG_DIR"

# ── Kill any stale processes from a previous run ───────────
stop_pid "$BOT_PID_FILE" "stale bot process"
stop_pid "$PHP_PID_FILE" "stale PHP process"

# ── Check ports are free ───────────────────────────────────
if ss -tlnp 2>/dev/null | grep -q ":${BOT_PORT} "; then
    warn "Port $BOT_PORT already in use — bot may already be running"
fi
if ss -tlnp 2>/dev/null | grep -q ":${PHP_PORT} "; then
    warn "Port $PHP_PORT already in use — PHP server may already be running"
fi

# ── Start Node.js bot ──────────────────────────────────────
echo ""
info "Starting Node.js bot on port $BOT_PORT..."
cd "$SCRIPT_DIR"
node bot/index.js >> "$BOT_LOG" 2>&1 &
BOT_PID=$!
echo "$BOT_PID" > "$BOT_PID_FILE"

# Wait briefly and confirm it didn't crash immediately
sleep 2
if ! kill -0 "$BOT_PID" 2>/dev/null; then
    die "Bot failed to start. Check log: $BOT_LOG"
fi
ok "Node.js bot running (PID $BOT_PID)"

# ── Start PHP built-in server ──────────────────────────────
info "Starting PHP dashboard on http://localhost:$PHP_PORT ..."
php -S "0.0.0.0:$PHP_PORT" -t "$WEB_DIR" >> "$PHP_LOG" 2>&1 &
PHP_PID=$!
echo "$PHP_PID" > "$PHP_PID_FILE"

sleep 1
if ! kill -0 "$PHP_PID" 2>/dev/null; then
    die "PHP server failed to start. Check log: $PHP_LOG"
fi
ok "PHP server running (PID $PHP_PID)"

# ── Ready ──────────────────────────────────────────────────
echo ""
echo -e "${GREEN}${BOLD}✅ Everything is running!${RESET}"
echo -e "   Dashboard : ${CYAN}http://localhost:$PHP_PORT${RESET}"
echo -e "   Bot API   : ${CYAN}http://localhost:$BOT_PORT${RESET}"
echo -e "   Bot log   : $BOT_LOG"
echo -e "   PHP log   : $PHP_LOG"
echo ""
echo -e "${YELLOW}Press Ctrl+C to stop both services.${RESET}"
echo ""

# ── Tail both logs live ────────────────────────────────────
tail -f "$BOT_LOG" "$PHP_LOG"
