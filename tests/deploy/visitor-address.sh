#!/usr/bin/env bash
#
# Whose address PHP and the access log get, tried with the kit's own Caddyfile
# on a real Caddy and PHP-FPM (Docker; CI runs it):
#
#   - a request from an address that is not Cloudflare's keeps its own address,
#     whatever it claims in Cf-Connecting-Ip;
#   - a request Cloudflare passes on carries the visitor's address.
#
# This machine plays Cloudflare the second time: its own address is the list.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
WORK="$(mktemp -d)"
VISITOR=203.0.113.9
trap 'docker rm -f central-test-caddy central-test-php >/dev/null 2>&1 || true' EXIT

mkdir -p "$WORK/public" "$WORK/run"
chmod -R 0777 "$WORK"
# shellcheck disable=SC2016
echo '<?php echo $_SERVER["REMOTE_ADDR"], " ", $_SERVER["HTTPS"] ?? "off";' > "$WORK/public/index.php"
printf '[global]\nerror_log = /proc/self/fd/2\n[www]\nuser = www-data\ngroup = www-data\nlisten = /run/php/php8.4-fpm.sock\nlisten.mode = 0666\npm = static\npm.max_children = 1\n' > "$WORK/fpm.conf"
docker run -d --name central-test-php -v "$WORK/public:/srv/central/public:ro" -v "$WORK/run:/run/php" \
    -v "$WORK/fpm.conf:/etc/central-fpm.conf:ro" php:8.4-fpm-alpine php-fpm -F -y /etc/central-fpm.conf >/dev/null

# serve <address list>: the kit's Caddyfile for "localhost", which Caddy gives a certificate of its own.
serve() {
    docker rm -f central-test-caddy >/dev/null 2>&1 || true
    CLOUDFLARE_IPS_FILE="$1" bash "$ROOT/deploy/caddy.sh" --print localhost > "$WORK/Caddyfile"
    docker run --rm -v "$WORK/Caddyfile:/etc/caddy/Caddyfile:ro" caddy:2.11.9 \
        caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
    docker run -d --name central-test-caddy --network host -v "$WORK/Caddyfile:/etc/caddy/Caddyfile:ro" \
        -v "$WORK/public:/srv/central/public:ro" -v "$WORK/run:/run/php" caddy:2.11.9 >/dev/null
}

# expect <answer> <what it proves>
expect() {
    local answer=""
    for _ in $(seq 1 30); do
        answer="$(curl -4 -sk -m 5 -H "Cf-Connecting-Ip: $VISITOR" -H "X-Forwarded-For: $VISITOR" https://localhost/ || true)"
        [ -n "$answer" ] && break
        sleep 1
    done
    if [ "$answer" != "$1" ]; then
        echo "NO   $2: expected '$1', PHP was told '$answer'"
        docker logs --tail 20 central-test-caddy
        exit 1
    fi
    echo "ok   $2"
}

serve "$ROOT/deploy/cloudflare-ips.txt"
expect "127.0.0.1 on" "a claim from an address that is not Cloudflare's is not believed"

echo '127.0.0.1/32' > "$WORK/ips.txt"
serve "$WORK/ips.txt"
expect "$VISITOR on" "behind Cloudflare, PHP is told the visitor's address"
docker exec central-test-caddy cat /var/log/caddy/central.log | grep -q "\"client_ip\":\"$VISITOR\"" \
    || { echo "NO   the access log does not name the visitor"; exit 1; }
echo "ok   the access log names the visitor, for CrowdSec"
