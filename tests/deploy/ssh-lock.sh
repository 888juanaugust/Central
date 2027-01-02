#!/usr/bin/env bash
#
# deploy/ssh-lock.sh on a real sshd with a real journal: who can sign in
# before it, after it, and after it was put back. It changes the SSH of the
# machine it runs on, so it runs on CI's throwaway machine and nowhere else.

set -euo pipefail

[ "${GITHUB_ACTIONS:-}" = true ] || { echo "CI only: this changes the SSH of the machine it runs on."; exit 1; }

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
WORK="$(mktemp -d)"
OUT="$WORK/out"
KEYS=/home/central/.ssh/authorized_keys

command -v sshd >/dev/null || [ -x /usr/sbin/sshd ] || { sudo apt-get update -q; sudo apt-get install -yq openssh-server; }
id central >/dev/null 2>&1 || sudo useradd -m -s /bin/bash central
echo "central:$(openssl rand -hex 16)" | sudo chpasswd
for name in owner limited; do ssh-keygen -q -t ed25519 -N '' -C "$name" -f "$WORK/$name"; done
sudo install -d -m 0700 -o central -g central /home/central/.ssh
sudo install -d -m 0700 /root/.ssh
sudo tee -a /root/.ssh/authorized_keys < "$WORK/owner.pub" >/dev/null
echo 'PasswordAuthentication yes' | sudo tee /etc/ssh/sshd_config.d/50-cloud-init.conf >/dev/null
printf 'PermitRootLogin yes\n' | sudo tee /etc/ssh/sshd_config.d/90-test.conf >/dev/null
sudo systemctl restart ssh

ok() { echo "ok   $*"; }
no() {
    echo "NO   $*"
    cat "$OUT" 2>/dev/null || true
    sudo journalctl -q -n 20 -t sshd -t sshd-session || true
    exit 1
}
signIn() { ssh -n -i "$WORK/$1" -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=10 -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null "$2@localhost" true 2>/dev/null; }
offersPasswords() { grep -q 'password' <<<"$(ssh -n -o PreferredAuthentications=none -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null central@localhost true 2>&1)"; }
keys() { printf '%s\n' "$@" | sudo tee "$KEYS" >/dev/null && sudo chown central:central "$KEYS" && sudo chmod 0600 "$KEYS"; }
# shellcheck disable=SC2024
lock() { sudo env SUDO_USER=central SSH_LOCK_WAIT="$1" bash "$ROOT/deploy/ssh-lock.sh" localhost > "$OUT" 2>&1; }
# The lock in the background, and a sign-in with the key <name> once it asks for one.
lockWhile() {
    lock "$1" &
    local run=$!
    for _ in $(seq 1 30); do
        grep -q 'Waiting for that session' "$OUT" && break
        sleep 1
    done
    signIn "$2" central || no "the key '$2' does not open a session while the lock waits"
    wait "$run"
}
asBefore() {
    offersPasswords || no "$1: passwords are still refused"
    signIn owner root || no "$1: root is still refused"
    ok "$1: SSH is as it was"
}

LIMITED="expiry-time=\"20991231\" $(cat "$WORK/limited.pub")"

keys "$LIMITED"
asBefore "before"
lock 5 && no "it locked SSH although the only key ends on a date"
asBefore "only a key that ends on a date"

keys "$LIMITED" "$(cat "$WORK/owner.pub")"
lock 5 && no "it stayed locked although nobody signed in"
asBefore "nobody signed in"

lockWhile 10 limited && no "a session with the key that ends counted"
asBefore "only the key that ends signed in"

lockWhile 60 owner || no "it did not stay locked after the owner signed in"
offersPasswords && no "passwords are still offered"
signIn owner root && no "root still signs in"
signIn owner central || no "the owner is locked out"
ok "the owner signed in: keys only, no root, and the owner still gets in"

lock 5 || no "a second run fails"
grep -q 'already' "$OUT" || no "a second run does not see that SSH is locked"
ok "a second run leaves it locked"
