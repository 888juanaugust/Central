#!/usr/bin/env bash
#
# The server's side of Cloudflare standing in front of the site; docs/DEPLOY.md,
# section 11, is the whole move, deploy/caddy.sh its first step.
#
#   sudo bash deploy/cloudflare.sh check    # changes nothing: what is right, what is not yet
#   sudo bash deploy/cloudflare.sh close    # the web ports answer Cloudflare only
#   sudo bash deploy/cloudflare.sh open     # the web ports answer everyone again
#
# `close` refuses while a name of the site does not answer through Cloudflare:
# closing then would take that name off the internet. Run it again after
# deploy/cloudflare-ips.txt changed. Run `open` BEFORE the proxy is switched
# off at Cloudflare. SSH is never touched.

set -euo pipefail

KIT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
IPS_FILE="$KIT/cloudflare-ips.txt"
CADDYFILE="${CADDYFILE:-/etc/caddy/Caddyfile}"
ACCESS_LOG="${ACCESS_LOG:-/var/log/caddy/central.log}"
# The pages the challenge rule covers (docs/DEPLOY.md, section 11).
SIGN_IN="/admin/login /portal/login /portal/password-reset/request"
WRONG=0

ok() { printf '  ok   %s\n' "$*"; }
no() {
    printf '  NO   %s\n' "$*"
    WRONG=1
}
ranges() { sed -e 's/#.*//' -e '/^[[:space:]]*$/d' "$IPS_FILE"; }
hosts() { sed -n 's/^\([a-z0-9-]*\.[a-z0-9.-]*\) {$/\1/p' "$CADDYFILE"; }
headers() { curl -sS -m 20 -o /dev/null -D - "$1" 2>/dev/null | tr -d '\r' || true; }

asRoot() { [ "$(id -u)" -eq 0 ] || { echo "Run as root (sudo)."; exit 1; }; }

everyNameIsProxied() {
    local host names
    names="$(hosts)"
    [ -n "$names" ] || no "no site in $CADDYFILE"
    for host in $names; do
        if grep -qi '^cf-ray:' <<<"$(headers "https://$host/")"; then
            ok "$host answers through Cloudflare"
        else
            no "$host does not answer through Cloudflare: its DNS record is not proxied, or the change has not reached this server yet"
        fi
    done
}

check() {
    local site published page path seen
    site="$(hosts | head -n 1)"

    echo "The names of the site"
    everyNameIsProxied
    if grep -q '^HTTP/[0-9.]* 200' <<<"$(headers "https://$site/")"; then
        ok "the home page opens"
    else
        no "the home page does not open: at Cloudflare, SSL/TLS must be Full (strict), and no rule may challenge the home page"
    fi

    echo "The pages as visitors get them"
    page="$(curl -sS -m 20 "https://$site/kontak" 2>/dev/null || true)"
    if grep -qE 'email-protection|email-decode' <<<"$page"; then
        no "Email Address Obfuscation is on at Cloudflare: it rewrites the addresses on every page; switch it off"
    else
        ok "email addresses are left as they are"
    fi
    if grep -q 'cloudflareinsights' <<<"$page"; then
        no "Web Analytics is on at Cloudflare: the privacy policy promises no analytics; switch its automatic setup off"
    else
        ok "no analytics script is added"
    fi
    for path in $SIGN_IN; do
        if grep -qi '^cf-mitigated: *challenge' <<<"$(headers "https://$site$path")"; then
            ok "$path asks for proof of a person"
        else
            no "$path does not ask for proof of a person: the Managed Challenge rule is missing or misses it"
        fi
    done

    echo "This server"
    published="$( (curl -fsS -m 20 https://www.cloudflare.com/ips-v4 && echo && curl -fsS -m 20 https://www.cloudflare.com/ips-v6) 2>/dev/null | sed '/^$/d' | sort || true)"
    if [ "$published" = "$(ranges | sort)" ]; then
        ok "Cloudflare's address list is the one it publishes"
    else
        no "Cloudflare's address list differs from $IPS_FILE, or could not be read: compare the two"
    fi
    # Only a request Caddy took from a Cloudflare address has two different ones.
    seen="$(tail -n 2000 "$ACCESS_LOG" 2>/dev/null | grep '"Cf-Ray"' \
        | sed -n 's/.*"remote_ip":"\([^"]*\)".*"client_ip":"\([^"]*\)".*/\1 \2/p' | awk '$1 != $2' | head -n 1 || true)"
    if [ -n "$seen" ]; then
        ok "Caddy sees the visitor's address, not Cloudflare's"
    else
        no "Caddy does not see the visitor's address yet: run deploy/caddy.sh, open the site once, check again (the log needs sudo)"
    fi
    if openssl s_client -servername "$site" -connect 127.0.0.1:443 </dev/null 2>/dev/null | openssl x509 -noout -checkend 604800 >/dev/null 2>&1; then
        ok "this server's own certificate is good for another week"
    else
        no "this server's own certificate ends within a week: journalctl -u caddy says why it was not renewed"
    fi

    [ "$WRONG" -eq 0 ] || exit 1
}

# Every rule this script made, whichever list it came from.
dropCloudflareRules() {
    local number
    while true; do
        number="$(ufw status numbered | sed -n 's/^\[ *\([0-9]*\)\].*# cloudflare *$/\1/p' | head -n 1)"
        [ -n "$number" ] || break
        ufw --force delete "$number" >/dev/null
    done
}

open() {
    ufw allow 80 >/dev/null
    ufw allow 443 >/dev/null
    dropCloudflareRules
}

close() {
    local range
    grep -q '^Status: active' <<<"$(ufw status)" || { echo "ufw is not active; run deploy/provision.sh first."; exit 1; }
    everyNameIsProxied
    if [ "$WRONG" -ne 0 ]; then
        echo "Nothing was changed: the web ports still answer everyone."
        exit 1
    fi
    # Everyone stays in until Cloudflare is, so no visitor meets a closed door meanwhile.
    open
    while read -r range; do
        ufw allow proto tcp from "$range" to any port 80,443 comment cloudflare >/dev/null
    done < <(ranges)
    ufw delete allow 80 >/dev/null
    ufw delete allow 443 >/dev/null
    if grep -qE '^(80|443|80,443)(/tcp)?( \(v6\))? +ALLOW( IN)? +Anywhere' <<<"$(ufw status)"; then
        echo "Cloudflare is let in, but another rule still opens a web port to everyone:  sudo ufw status numbered"
        exit 1
    fi
    echo "The web ports answer Cloudflare only. To undo:  sudo bash deploy/cloudflare.sh open"
}

case "${1:-}" in
    check) check ;;
    close)
        asRoot
        close
        ;;
    open)
        asRoot
        open
        echo "The web ports answer everyone."
        ;;
    *)
        echo "Usage: sudo bash deploy/cloudflare.sh check|close|open"
        exit 1
        ;;
esac
