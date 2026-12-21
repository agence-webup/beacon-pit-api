#!/usr/bin/env bash
#
# End-to-end check of the whole chain with the REAL Node client (beaconpit-node):
#   Laravel WebSocket server  <->  Node client (LED hardware off)  and the sender API.
#
# It runs entirely inside the Sail container, on spare ports and on the TESTING database, so it touches neither the
# development WebSocket server (port 8080), nor your panel, nor your development data.
#
#   ./scripts/e2e-node-client.sh                 # beaconpit-node is expected next to this project
#   BEACONPIT_NODE_DIR=/path/to/beaconpit-node ./scripts/e2e-node-client.sh
#
# Needs: ./vendor/bin/sail up -d, and `npm install` done once in beaconpit-node.
#
# In CI (job e2e of .github/workflows/ci.yml) the "inside" part runs directly on the runner:
#   E2E_APP_DIR=<this checkout> E2E_NODE_RUN_DIR=<beaconpit-node checkout> ./scripts/e2e-node-client.sh --inside

set -uo pipefail

if [ "${1:-}" != "--inside" ]; then
    cd "$(dirname "$0")/.."
    NODE_DIR="${BEACONPIT_NODE_DIR:-../beacon-pit-node}"

    [ -f "$NODE_DIR/src/index.js" ] || { echo "beaconpit-node not found at $NODE_DIR (set BEACONPIT_NODE_DIR)"; exit 2; }
    [ -d "$NODE_DIR/node_modules/ws" ] || { echo "Run npm install in $NODE_DIR first"; exit 2; }

    CONTAINER="$(docker ps --filter "name=laravel.test" --format '{{.Names}}' | head -1)"
    [ -n "$CONTAINER" ] || { echo "The Sail container is not running (./vendor/bin/sail up -d)"; exit 2; }

    docker exec "$CONTAINER" rm -rf /tmp/e2e-node
    docker exec "$CONTAINER" mkdir -p /tmp/e2e-node
    tar -C "$NODE_DIR" --exclude=.env --exclude=.env.* --exclude=.git --exclude=examples -cf - src package.json node_modules | docker exec -i "$CONTAINER" tar -C /tmp/e2e-node -xf -
    docker cp "$0" "$CONTAINER:/tmp/e2e-node-client.sh"
    docker exec -t "$CONTAINER" bash /tmp/e2e-node-client.sh --inside
    status=$?
    docker exec "$CONTAINER" rm -rf /tmp/e2e-node /tmp/e2e-node-client.sh
    exit $status
fi

# ---------------------------------------------------------------- inside the container
cd "${E2E_APP_DIR:-/var/www/html}"
NODE_RUN_DIR="${E2E_NODE_RUN_DIR:-/tmp/e2e-node}"

export DB_DATABASE=testing
export APP_ENV=testing
export CACHE_STORE=array
export SESSION_DRIVER=array
export QUEUE_CONNECTION=sync
export DISPLAY_WS_PORT=18090
export DISPLAY_WS_HOST=127.0.0.1
export API_RATE_LIMIT_PER_KEY=1000

WS_LOG=/tmp/e2e-ws.log
API_LOG=/tmp/e2e-api.log
NODE_LOG=/tmp/e2e-node.log
PIDS=()
FAILED=0

pass() { printf '  \033[32mPASS\033[0m  %s\n' "$1"; }
fail() { printf '  \033[31mFAIL\033[0m  %s\n' "$1"; FAILED=$((FAILED + 1)); }

# wait_for <seconds> <description> <shell expression>: evaluates the expression again at every poll until it succeeds.
wait_for() {
    local seconds="$1" description="$2" expression="$3"
    local i
    for ((i = 0; i < seconds * 5; i++)); do
        if eval "$expression" >/dev/null 2>&1; then pass "$description"; return 0; fi
        sleep 0.2
    done
    fail "$description (timed out after ${seconds}s)"
    return 1
}

node_logged() { grep -q -- "$1" "$NODE_LOG"; }
tinker() { php artisan tinker --no-interaction --execute="$1" 2>/dev/null | tail -1; }

cleanup() {
    for pid in "${PIDS[@]:-}"; do kill "$pid" 2>/dev/null; done
    sleep 0.3
    tinker 'App\Models\Display::query()->where("identifier", "e2e-display")->delete(); App\Models\AuthorizedSender::query()->where("identifier", "e2e-sender")->delete(); App\Models\Content::query()->where("name", "E2E text")->delete(); App\Models\Alert::query()->delete(); echo "cleaned";' >/dev/null
}
trap cleanup EXIT

echo "End-to-end: Laravel WebSocket server <-> real Node client <-> sender API (testing database, spare ports)"

php artisan migrate --force --no-interaction >/dev/null 2>&1 || { echo "Cannot migrate the testing database"; exit 2; }
cleanup_before=$(tinker 'App\Models\Display::query()->where("identifier", "e2e-display")->delete(); App\Models\AuthorizedSender::query()->where("identifier", "e2e-sender")->delete(); echo "ok";')

# --- fixtures
DISPLAY_TOKEN="$(tinker '$d = App\Models\Display::factory()->create(["identifier" => "e2e-display", "name" => "E2E", "enabled" => true, "brightness" => 100]); echo $d->generateToken();')"
SENDER_KEY="$(php artisan sender:create "E2E sender" --identifier=e2e-sender --ability=alerts --ability=orders --no-interaction 2>/dev/null | grep -o 'lps_[A-Za-z0-9]*' | head -1)"
tinker 'app(App\Support\Modules\ContentModuleSync::class)->sync(App\Models\Content::factory()->create(["name" => "E2E text"]), "text", ["message" => "E2E"]); echo "content";' >/dev/null

[ -n "$DISPLAY_TOKEN" ] && [ -n "$SENDER_KEY" ] && pass "fixtures created (display, sender key, content)" || { fail "fixtures"; exit 1; }

# --- servers
php artisan display:websocket >"$WS_LOG" 2>&1 & PIDS+=($!)
php artisan serve --host=127.0.0.1 --port=18091 --no-reload >"$API_LOG" 2>&1 & PIDS+=($!)
wait_for 10 "WebSocket server listening on :18090" 'grep -q listening "$WS_LOG"'
wait_for 10 "API server answering on :18091" 'curl -sf -o /dev/null http://127.0.0.1:18091/up'

# --- the real Node client
(cd "$NODE_RUN_DIR" && NODE_ENV=development LED_ENABLED=false LARAVEL_WS_URL=ws://127.0.0.1:18090/ws DISPLAY_IDENTIFIER=e2e-display DISPLAY_TOKEN="$DISPLAY_TOKEN" HTTP_ENABLED=false node src/index.js >"$NODE_LOG" 2>&1) & PIDS+=($!)
wait_for 10 "Node client authenticated (hello.ack)" 'node_logged "Authentication successful"'
wait_for 10 "Laravel marks the display connected (last_seen_at)" 'test "$(tinker "echo App\\Models\\Display::where(\"identifier\", \"e2e-display\")->whereNotNull(\"last_seen_at\")->count();")" = 1'
wait_for 70 "the client sends its status report (shown on the display page)" 'test "$(tinker "echo App\\Models\\Display::where(\"identifier\", \"e2e-display\")->whereNotNull(\"client_status_at\")->count();")" = 1'

# --- a content sent from Laravel reaches the client and is acknowledged
php artisan display:send e2e-display "E2E text" --no-interaction >/dev/null 2>&1
wait_for 10 "the client validated and drew the frame" 'node_logged "Display validated"'
wait_for 10 "Laravel received the acknowledgement (frame acknowledged)" 'test "$(tinker "echo App\\Models\\DisplayFrame::where(\"status\", \"acknowledged\")->count();")" -ge 1'

# --- an alert pushed through the API takes over the panel, then goes away
curl -s -o /dev/null -w "%{http_code}" -X POST http://127.0.0.1:18091/api/alerts -H "Authorization: Bearer $SENDER_KEY" -H "Content-Type: application/json" -d '{"external_id":"e2e-1","level":"critical","title":"E2E ALERT"}' | grep -q 201 && pass "the sender API accepted the alert (201)" || fail "the sender API refused the alert"
wait_for 10 "the alert reached the client" 'node_logged "(E2E ALERT"'
curl -s -o /dev/null -w "%{http_code}" -X POST http://127.0.0.1:18091/api/alerts/e2e-1/resolve -H "Authorization: Bearer $SENDER_KEY" | grep -q 200 && pass "the alert was resolved through the API (200)" || fail "resolving the alert"

# --- brightness changed in the admin reaches the panel
tinker 'App\Models\Display::where("identifier", "e2e-display")->first()->update(["brightness" => 40]); echo "set";' >/dev/null
wait_for 10 "the new brightness reached the client" 'node_logged "Brightness: 40%"' || tinker '$d = App\Models\Display::where("identifier", "e2e-display")->first(); echo "DIAG brightness=".$d->brightness." applied=".var_export($d->applied_brightness, true)." frames=".$d->frames()->pluck("status")->implode(",");'

# --- the client survives the server going away and comes back on its own
kill "${PIDS[0]}" 2>/dev/null
wait_for 10 "the client noticed the server went away" 'node_logged "Disconnected"'
php artisan display:websocket >>"$WS_LOG" 2>&1 & PIDS[0]=$!
wait_for 15 "the client reconnected by itself and authenticated again" 'test "$(grep -c "Authentication successful" "$NODE_LOG")" -ge 2'

# --- nothing the client printed looks like a crash or leaks the token
grep -qiE "unhandled|TypeError|ReferenceError|uncaught" "$NODE_LOG" && fail "the client logged an unexpected error" || pass "no crash in the client log"
grep -q "$DISPLAY_TOKEN" "$NODE_LOG" "$WS_LOG" "$API_LOG" 2>/dev/null && fail "the display token appears in a log" || pass "the display token is in none of the logs"

echo
if [ "$FAILED" -eq 0 ]; then printf '\033[32mEnd-to-end OK\033[0m\n'; else printf '\033[31m%d check(s) failed\033[0m (logs: %s %s %s)\n' "$FAILED" "$WS_LOG" "$API_LOG" "$NODE_LOG"; tail -20 "$NODE_LOG"; fi
exit $FAILED
