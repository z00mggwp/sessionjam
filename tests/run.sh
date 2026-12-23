#!/usr/bin/env bash
# Opens pages of a real PHP server at the same time, and compares what sessionjam says with what curl measures
set -euo pipefail
cd "$(dirname "$0")/.."
T=$(mktemp -d); mkdir "$T/s1" "$T/s2" "$T/s3"
export SESSIONJAM_LOG=$T/log
fail() { echo "FAIL $*"; cat "$T/server" 2> /dev/null | tail -20; exit 1; }

# 1. A program does the same with and without it
php tests/same.php "$T/s1" > "$T/without"
php -d auto_prepend_file="$PWD/sessionjam.php" tests/same.php "$T/s2" > "$T/with"
cat "$T/s1/sess_late" > "$T/late1"; cat "$T/s2/sess_late" > "$T/late2"
diff "$T/without" "$T/with" || fail "the same program does something else"
cmp "$T/late1" "$T/late2" && grep -q 'from the end' "$T/late2" || fail "the shutdown function"
rm -f "$T/log"

# It must not disturb a program when it cannot write
SESSIONJAM_LOG=/proc/nothing/log php -d auto_prepend_file="$PWD/sessionjam.php" tests/same.php "$(mktemp -d)" > "$T/with"
diff "$T/without" "$T/with" || fail "a log that cannot be written"

# 2. Real requests
if [ -n "${FPM:-}" ]; then
  # nginx and PHP-FPM, both started here and as this user
  cat > "$T/fpm.conf" <<C
[global]
error_log = $T/server
daemonize = no
[www]
listen = 127.0.0.1:9765
pm = static
pm.max_children = 8
env[SESSIONJAM_LOG] = $T/log
php_admin_value[auto_prepend_file] = $PWD/sessionjam.php
php_value[session.save_path] = $T/s3
C
  cat > "$T/nginx.conf" <<C
pid $T/pid; error_log $T/nginx.log; daemon off;
events {}
http {
  access_log off; client_body_temp_path $T/1; proxy_temp_path $T/2; fastcgi_temp_path $T/3; uwsgi_temp_path $T/4; scgi_temp_path $T/5;
  server {
    listen 127.0.0.1:8765; root $PWD/tests/app;
    location ~ ^(.+\.php)(/.*)?\$ { include /etc/nginx/fastcgi_params; fastcgi_param SCRIPT_FILENAME \$document_root\$1; fastcgi_pass 127.0.0.1:9765; }
  }
}
C
  "$FPM" --fpm-config "$T/fpm.conf" & servers=$!
  nginx -c "$T/nginx.conf" -e "$T/nginx.log" & servers="$servers $!"
else
  PHP_CLI_SERVER_WORKERS=8 php -d auto_prepend_file="$PWD/sessionjam.php" -d session.save_path="$T/s3" -d error_reporting=-1 -d display_errors=1 \
    -S 127.0.0.1:8765 -t tests/app > "$T/server" 2>&1 & servers=$!
fi
trap 'kill $servers 2> /dev/null || true' EXIT
for _ in $(seq 50); do curl -sf -o /dev/null http://127.0.0.1:8765/login.php && break; sleep 0.1; done
rm -f "$T/log"
curl -s -c "$T/jar" http://127.0.0.1:8765/login.php > "$T/id"
get() { curl -s -b "$T/jar" -w ' %{time_total}' "http://127.0.0.1:8765$1" > "$T/$2"; }
# Opens $1, and 0.3 s later /stats. Prints how long /stats took, in ms
behind() { get "$1" slow & local p=$!; sleep 0.3; get /stats.php fast; wait $p; awk '{printf "%d", $NF * 1000}' "$T/fast"; }
near() { [ "$1" -gt $(($2 - 150)) ] && [ "$1" -lt $(($2 + 250)) ] || fail "$3: $1 ms, not about $2 ms"; }

near "$(behind /export.php)" 1200 "behind /export"
[ "$(cut -d' ' -f1 "$T/fast")" = mia ] || fail "$(cat "$T/fast")"
near "$(behind '/order.php/17?card=1234')" 700 "behind /order"
near "$(behind /export-fixed.php)" 20 "after the first advice"
near "$(behind /order-fixed.php)" 20 "after the second advice"
[ "$(curl -s http://127.0.0.1:8765/own.php)" = own ] || fail own
php sessionjam.php | tee "$T/said"
said() { grep -qF -- "$1" "$T/said" || fail "it does not say: $1"; }
said '9 requests with a session. 2 waited, '
said '/export.php made others wait for 1.'
said "app/export.php:2"
said "It never changed \$_SESSION. Use session_start(['read_and_close' => true])"
said '/order.php/* made others wait for '
said "Call session_write_close() after the last change to \$_SESSION"
said 'handler of their own: /own.php'
! grep -q 'fixed.php made' "$T/said" || fail "it blames the fixed pages"
! grep -qF "$(cat "$T/id")" "$T/log" || fail "the session id is in the log"
! grep -q 1234 "$T/log" || fail "the query is in the log"
! grep -i 'warning\|deprecated\|fatal' "$T/server" "$T/slow" "$T/fast" || fail "messages"
php sessionjam.php --fail-above 5 > /dev/null || fail "--fail-above 5"
! php sessionjam.php --fail-above 1 > /dev/null || fail "--fail-above 1"

# 3. Three requests in a row wait for each other
php sessionjam.php --clear > /dev/null
for i in 1 2 3; do get /export.php "q$i" & sleep 0.1; done; sleep 4.8
php sessionjam.php | tee "$T/said"
said '3 requests with a session. 2 waited, 4.'
said '/export.php waited 2 times, up to 2.'
echo "ALL GOOD, ${FPM:-built-in server}, PHP $(php -r 'echo PHP_VERSION;')"
