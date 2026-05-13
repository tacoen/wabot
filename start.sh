#!/usr/bin/env bash
# ═══════════════════════════════════════════════════════════
#  walini — Start Script (Baileys edition)
#  Usage: bash start.sh
# ═══════════════════════════════════════════════════════════
set -e

RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'
CYAN='\033[0;36m'; BOLD='\033[1m'; RESET='\033[0m'

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BOT_DIR="$SCRIPT_DIR/bot"
WEB_DIR="$SCRIPT_DIR/web"
LOG_DIR="$SCRIPT_DIR/logs"
BOT_LOG="$LOG_DIR/bot.log"
PHP_LOG="$LOG_DIR/php.log"
BOT_PID_FILE="$SCRIPT_DIR/.bot.pid"
PHP_PID_FILE="$SCRIPT_DIR/.php.pid"
ENV_FILE="$SCRIPT_DIR/.env"

# ── Read .env ──────────────────────────────────────────────
BOT_PORT=3001
PHP_PORT=8080
BIND_HOST="0.0.0.0"
if [[ -f "$ENV_FILE" ]]; then
    _p=$(grep -E '^BOT_API_PORT=' "$ENV_FILE" | cut -d= -f2 | tr -d ' \r')
    [[ -n "$_p" ]] && BOT_PORT="$_p"
    _h=$(grep -E '^BIND_HOST=' "$ENV_FILE" | cut -d= -f2 | tr -d ' \r')
    [[ -n "$_h" ]] && BIND_HOST="$_h"
fi

info()  { echo -e "${CYAN}[INFO]${RESET}  $*"; }
ok()    { echo -e "${GREEN}[OK]${RESET}    $*"; }
warn()  { echo -e "${YELLOW}[WARN]${RESET}  $*"; }
die()   { echo -e "${RED}[ERROR]${RESET} $*" >&2; exit 1; }

is_running() { [[ -f "$1" ]] && kill -0 "$(cat "$1")" 2>/dev/null; }
stop_pid() {
    if is_running "$1"; then
        kill "$(cat "$1")" 2>/dev/null && ok "Stopped $2"
        rm -f "$1"
    fi
}
cleanup() {
    echo ""; info "Shutting down..."
    stop_pid "$BOT_PID_FILE" "Node.js bot"
    stop_pid "$PHP_PID_FILE" "PHP server"
    info "Logs saved → $LOG_DIR"; exit 0
}
trap cleanup SIGINT SIGTERM

echo ""
echo -e "${BOLD}╔══════════════════════════════════════╗${RESET}"
echo -e "${BOLD}║    💬  walini (Baileys) — Starting   ║${RESET}"
echo -e "${BOLD}╚══════════════════════════════════════╝${RESET}"
echo ""

info "Checking dependencies..."
command -v node >/dev/null 2>&1 || die "node not found."
command -v php  >/dev/null 2>&1 || die "php not found."
ok "node $(node -v)"
ok "php $(php -r 'echo PHP_VERSION;')"

[[ -f "$ENV_FILE" ]] || die ".env not found — copy .env.example to .env and edit it."
ok ".env found (BIND_HOST=$BIND_HOST)"

[[ -d "$SCRIPT_DIR/node_modules" ]] || { info "Running npm install..."; cd "$SCRIPT_DIR" && npm install; }

[[ -d "$BOT_DIR" ]] || die "bot/ not found"
[[ -d "$WEB_DIR" ]] || die "web/ not found"
mkdir -p "$LOG_DIR" "$SCRIPT_DIR/uploads" "$SCRIPT_DIR/.baileys_auth"

stop_pid "$BOT_PID_FILE" "stale bot"
stop_pid "$PHP_PID_FILE" "stale PHP"

ss -tlnp 2>/dev/null | grep -q ":${BOT_PORT} " && warn "Port $BOT_PORT already in use"
ss -tlnp 2>/dev/null | grep -q ":${PHP_PORT} " && warn "Port $PHP_PORT already in use"

echo ""
info "Starting Node.js bot on $BIND_HOST:$BOT_PORT..."
cd "$SCRIPT_DIR"
export BOT_API_HOST="$BIND_HOST"
node bot/index.js >> "$BOT_LOG" 2>&1 &
BOT_PID=$!
echo "$BOT_PID" > "$BOT_PID_FILE"
sleep 2
kill -0 "$BOT_PID" 2>/dev/null || die "Bot failed to start. Check: $BOT_LOG"
ok "Node.js bot running (PID $BOT_PID)"

info "Starting PHP dashboard on http://$BIND_HOST:$PHP_PORT..."
php -S "$BIND_HOST:$PHP_PORT" -t "$WEB_DIR" >> "$PHP_LOG" 2>&1 &
PHP_PID=$!
echo "$PHP_PID" > "$PHP_PID_FILE"
sleep 1
kill -0 "$PHP_PID" 2>/dev/null || die "PHP failed to start. Check: $PHP_LOG"
ok "PHP server running (PID $PHP_PID)"

echo ""
echo -e "${GREEN}${BOLD}✅ Everything is running!${RESET}"
echo -e "   Dashboard : ${CYAN}http://$BIND_HOST:$PHP_PORT${RESET}"
echo -e "   Bot API   : ${CYAN}http://$BIND_HOST:$BOT_PORT${RESET}"
echo -e "   Bot log   : $BOT_LOG"
echo -e "   PHP log   : $PHP_LOG"
echo ""
echo -e "${YELLOW}Press Ctrl+C to stop both services.${RESET}"
echo ""

tail -f "$BOT_LOG" "$PHP_LOG"