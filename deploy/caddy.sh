#!/usr/bin/env bash
#
# Caddy from its own signed repository, and the kit's Caddyfile for one domain:
#
#   sudo bash deploy/caddy.sh erp.example.co.id
#   bash deploy/caddy.sh --print erp.example.co.id     # only show the file
#
# Ubuntu's own Caddy is too old for the Caddyfile: it cannot tell a visitor
# from a proxy in front (trusted_proxies, client_ip). Idempotent, and the way
# to update Caddy: provision.sh and harden.sh run it too. The new file is
# checked before it replaces the old one, which is kept in /root/caddy-backup.
# The monitor site stays when it is there; harden.sh passes its name and
# password hash (MONITOR_USER, MONITOR_HASH) the first time.

set -euo pipefail

PRINT=false
if [ "${1:-}" = "--print" ]; then
    PRINT=true
    shift
fi
DOMAIN="${1:?Usage: sudo bash deploy/caddy.sh <domain>}"
KIT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
IPS_FILE="${CLOUDFLARE_IPS_FILE:-$KIT/cloudflare-ips.txt}"
TARGET=/etc/caddy/Caddyfile
MONITOR_USER="${MONITOR_USER:-}"
MONITOR_HASH="${MONITOR_HASH:-}"

say() { printf '\n==> %s\n' "$*"; }

render() {
    local ips
    ips="$(sed -e 's/#.*//' -e '/^[[:space:]]*$/d' "$IPS_FILE" | paste -sd ' ' -)"
    [ -n "$ips" ] || { echo "$IPS_FILE holds no address." >&2; return 1; }
    if [ -n "$MONITOR_HASH" ]; then
        sed -e "s|__DOMAIN__|$DOMAIN|g" -e "s|__CLOUDFLARE_IPS__|$ips|" \
            -e "s|__MONITOR_USER__|$MONITOR_USER|" -e "s|__MONITOR_HASH__|$MONITOR_HASH|" "$KIT/Caddyfile"
    else
        sed -e "s|__DOMAIN__|$DOMAIN|g" -e "s|__CLOUDFLARE_IPS__|$ips|" \
            -e '/^# monitor-begin$/,/^# monitor-end$/d' "$KIT/Caddyfile"
    fi
}

if $PRINT; then
    render
    exit 0
fi

[ "$(id -u)" -eq 0 ] || { echo "Run as root (sudo)."; exit 1; }

say "Caddy, from its own signed apt repository"
if [ ! -f /etc/apt/keyrings/caddy.gpg ]; then
    mkdir -p /etc/apt/keyrings
    curl -fsSL https://dl.cloudsmith.io/public/caddy/stable/gpg.key | gpg --dearmor -o /etc/apt/keyrings/caddy.gpg
fi
chmod 0644 /etc/apt/keyrings/caddy.gpg
echo "deb [signed-by=/etc/apt/keyrings/caddy.gpg] https://dl.cloudsmith.io/public/caddy/stable/deb/debian any-version main" > /etc/apt/sources.list.d/caddy.list
apt-get update -q --allow-releaseinfo-change-label
# The Caddyfile in place is ours: an update of the package never replaces it.
DEBIAN_FRONTEND=noninteractive apt-get install -yq -o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold caddy
caddy version

say "Caddyfile ($DOMAIN)"
if [ -z "$MONITOR_HASH" ] && grep -q 'basic_auth' "$TARGET" 2>/dev/null; then
    read -r MONITOR_USER MONITOR_HASH < <(awk '/basic_auth/ { getline; print $1, $2; exit }' "$TARGET")
fi
mkdir -p /var/log/caddy
chown caddy:caddy /var/log/caddy
chmod 0750 /var/log/caddy

NEW="$(mktemp /etc/caddy/.Caddyfile.XXXXXX)"
trap 'rm -f "$NEW"' EXIT
render > "$NEW"
chmod 0644 "$NEW"
# As the caddy user: the check opens the log files, and one made by root would stop Caddy from writing it.
if ! runuser -u caddy -- env HOME=/var/lib/caddy caddy validate --config "$NEW" --adapter caddyfile; then
    echo "The new Caddyfile does not pass Caddy's own check. Nothing was changed: the old one still serves."
    exit 1
fi

BACKUP=""
if [ -f "$TARGET" ] && ! cmp -s "$TARGET" "$NEW"; then
    mkdir -p /root/caddy-backup
    BACKUP="/root/caddy-backup/Caddyfile.$(date +%Y%m%d-%H%M%S)"
    cp -p "$TARGET" "$BACKUP"
fi
mv -f "$NEW" "$TARGET"
trap - EXIT
systemctl enable caddy >/dev/null
if ! systemctl reload-or-restart caddy; then
    echo "Caddy refused the new Caddyfile."
    if [ -n "$BACKUP" ]; then
        cp -p "$BACKUP" "$TARGET"
        systemctl restart caddy
        echo "The old one is back in place and serving."
    fi
    exit 1
fi
echo "Caddy serves $DOMAIN${BACKUP:+; the Caddyfile before this one is $BACKUP}."
