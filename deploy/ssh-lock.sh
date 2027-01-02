#!/usr/bin/env bash
#
# SSH with a key only: no passwords, no root, the central user alone
# (deploy/sshd/00-central.conf). harden.sh runs it; by itself:
#
#   sudo bash deploy/ssh-lock.sh erp.example.co.id      # from a session as central
#
# It cannot lock its owner out. It starts only from sudo as the central user,
# the one way to root afterwards, and only when that user has a key that gives
# a lasting, full sign-in. After the change it waits for a NEW session with
# such a key. No session within five minutes, a file sshd refuses, a run that
# is cut off: SSH is put back as it was. Idempotent.

set -euo pipefail

DOMAIN="${1:?Usage: sudo bash deploy/ssh-lock.sh <domain>}"
APP_USER=central
KIT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
KEYS="${AUTHORIZED_KEYS:-/home/$APP_USER/.ssh/authorized_keys}"
SSHD_DIR="${SSHD_DIR:-/etc/ssh/sshd_config.d}"
BACKUP_DIR="${SSHD_BACKUP_DIR:-/root/sshd-backup}"
WAIT="${SSH_LOCK_WAIT:-300}"
OURS="$SSHD_DIR/00-central.conf"
# The image's file says PasswordAuthentication yes. sshd keeps the first value
# it reads, so ours sorts first, and the image's file goes aside anyway.
IMAGE="$SSHD_DIR/50-cloud-init.conf"

[ "$(id -u)" -eq 0 ] || { echo "Run as root (sudo)."; exit 1; }

# The fingerprints of the keys a person can keep using: a key that ends on a
# date, runs one command or opens no terminal is not one of them.
lastingKeys() {
    [ -f "$KEYS" ] || return 0
    tr -d '\r' < "$KEYS" \
        | awk '/^[ \t]*(#|$)/ { next }
            { options = $0; sub(/(^|[ \t])(ssh-|ecdsa-|sk-)[^ \t]+[ \t]+AAAA.*/, "", options) }
            options !~ /restrict|no-pty|command=|expiry-time=/' \
        | { ssh-keygen -lf - 2>/dev/null || true; } \
        | grep -oE 'SHA256:[A-Za-z0-9+/]+' || true
}

# A session with one of those keys since the change, by sshd's own log.
someoneSignedIn() {
    local seen
    seen="$(journalctl -q -o cat --since "@$SINCE" -t sshd -t sshd-session 2>/dev/null \
        | grep "^Accepted publickey for $APP_USER from " | grep -oE 'SHA256:[A-Za-z0-9+/]+' || true)"
    [ -n "$seen" ] && grep -qxF "$seen" <<<"$(lastingKeys)"
}

if [ -z "$(lastingKeys)" ]; then
    cat <<STOP
Nothing was changed. $KEYS holds no key that gives you a lasting, full
sign-in, and passwords and root would stop working. On your own computer:

  ssh-keygen -t ed25519        (if it says the key exists already, answer n: use that one)

Put the one line of the .pub file it names into $KEYS,
sign in with  ssh $APP_USER@$DOMAIN  and run this again from there.
STOP
    exit 1
fi
if cmp -s "$KIT/sshd/00-central.conf" "$OURS" && [ ! -f "$IMAGE" ]; then
    echo "SSH takes keys only already."
    exit 0
fi
if [ "${SUDO_USER:-}" != "$APP_USER" ]; then
    echo "Nothing was changed. Root cannot sign in afterwards, so sudo as $APP_USER must work first:"
    echo "sign in with  ssh $APP_USER@$DOMAIN  and run this from there, with sudo and that user's password."
    exit 1
fi

BEFORE="$(mktemp -d)"
cp -a "$SSHD_DIR/." "$BEFORE/"
PROVEN=false
finish() {
    local status=$?
    set +e
    trap - EXIT
    if ! $PROVEN; then
        rm -f "$OURS"
        cp -a "$BEFORE/." "$SSHD_DIR/"
        systemctl restart ssh
        echo "SSH is as it was before."
        status=1
    fi
    rm -rf "$BEFORE"
    exit "$status"
}
trap finish EXIT
trap 'exit 1' HUP INT TERM

install -m 0644 "$KIT/sshd/00-central.conf" "$OURS"
if [ -f "$IMAGE" ]; then
    mkdir -p "$BACKUP_DIR"
    mv -f "$IMAGE" "$BACKUP_DIR/"
fi
sshd -t
systemctl restart ssh
SINCE="$(date +%s)"

cat <<WAITING
SSH takes keys only now. Keep this window open. Open a NEW window on your own
computer and sign in there:

  ssh $APP_USER@$DOMAIN                     (behind Cloudflare: the server's address, not the domain)

Waiting for that session, $((WAIT / 60)) minutes at most. Without it SSH is put back as it was.
WAITING
until someoneSignedIn; do
    if [ "$(($(date +%s) - SINCE))" -ge "$WAIT" ]; then
        echo "Nobody signed in with a key of their own."
        exit 1
    fi
    sleep 3
done
PROVEN=true
echo "Your new session works: passwords and root stay locked out."
