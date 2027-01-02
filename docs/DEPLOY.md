# Deploying Central

One server: PHP behind Caddy, PostgreSQL, Redis, a queue worker under supervisor and the
scheduler in cron. The code lives in `/srv/central` and runs as the `central` user. The
kit under `deploy/` does the mechanical parts: `provision.sh` the server, `deploy.sh` a
release, `ssh-lock.sh` the SSH door, `caddy.sh` the web server, `cloudflare.sh` the web ports behind Cloudflare, and
`Caddyfile`, `supervisor/` and `logrotate/` are the service files. This page is the
runbook those files implement.

## 1. The server

`bash deploy/provision.sh erp.example.co.id` as root on Ubuntu 24.04: the `central`
user, the firewall (SSH, 80, 443; PostgreSQL and Redis listen on `127.0.0.1` only), PHP
8.4 with `pdo_pgsql intl bcmath mbstring gd zip curl redis` and PHP-FPM, PostgreSQL 16,
Redis 7 (`maxmemory 512mb`, `noeviction`: the queue fails loudly rather than losing
jobs), Caddy 2 from Caddy's own repository (`deploy/caddy.sh`), supervisor, the cron line, Node 22 for the asset build only. It is
idempotent and stops before what it cannot decide: the database password, `.env`, and
the hardening. Put your own public key in `/home/central/.ssh/authorized_keys`, sign in as
`central` with it, and from that session `sudo bash deploy/harden.sh erp.example.co.id`
locks root and passwords out of SSH (only once you signed in from a second window, else it
puts SSH back as it was), turns on security updates, auditd and CrowdSec, and installs Docker for the
monitoring stack; section 10 and [BLUE-TEAM.md](BLUE-TEAM.md) say the rest.

## 2. The `.env`

Start from `.env.example`. In production:

| Setting | Value | Why |
|---|---|---|
| `APP_ENV` | `production` | `erp:install --fresh` is refused, passwords are checked against known breaches |
| `APP_DEBUG` | `false` | a debug page shows code and settings to whoever hits an error |
| `APP_URL` | `https://erp.example.co.id` | signed print links and emailed links use it |
| `APP_KEY` | generated once (`php artisan key:generate`) | see below |
| `SESSION_SECURE_COOKIE` | `true` | the session cookie travels over HTTPS only |
| `TRUSTED_PROXIES` | `127.0.0.1` | Caddy on the same server; it stays so behind Cloudflare, since Caddy already tells PHP the visitor's address |
| `DB_*` | the `central` database and user | |
| `QUEUE_CONNECTION`, `CACHE_STORE` | `redis` | the scheduler's locks, the queue and the alert throttle need Redis |
| `MAIL_*` | the company's SMTP | invitations, tax invoices, the aging notice and the health alert |
| `LOG_CHANNEL` | `daily` | 14 days of application log, rotated by itself |
| `BACKUP_DISK` | `s3` | the bucket (section 6) |
| `BACKUP_ENCRYPTION_KEY` | from `php artisan central:backup-key` | kept off the server too |
| `AWS_*` | the bucket's keys; `AWS_ENDPOINT` for R2 or B2 | |
| `OPS_ALERT_EMAIL` | an address besides the administrators, optional | |
| `WHATSAPP_PROVIDER`, `WHATSAPP_TOKEN`, `WHATSAPP_ALERT_TO` | empty until a provider is chosen | the WhatsApp copy of the health and security alerts |

**The application key encrypts personal data** (national IDs, tax IDs and bank account
numbers; see [PRIVACY.md](PRIVACY.md)) and the two-factor secrets. Keep a copy outside
the server, apart from the backups and apart from the backup key: a backup without the
application key cannot be read back in full. To change it, put the old one in
`APP_PREVIOUS_KEYS`.

## 3. First install

```bash
cd /srv/central
bash deploy/deploy.sh --first                # composer, the asset build, .env and APP_KEY
# fill .env (section 2), then:
php artisan erp:install --no-interaction --company="PT Example" --currency=IDR \
  --admin-email=owner@example.co.id            # no --admin-password: one is made and printed once
php artisan storage:link                     # the public site's images
php artisan optimize && php artisan filament:optimize
sudo chown -R central:www-data storage bootstrap/cache && sudo chmod -R 775 storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod g+s {} +   # new files keep the group
systemctl reload caddy                       # once the domain's A record points here
```

Staff sign-in by mail domain: set `STAFF_EMAIL_DOMAIN=javaindo.org` in `.env` and run
`php artisan config:cache`. From then on only an address on that domain can hold an active
staff login (the Users screen and every import refuse others); the Portal and System service
accounts are exempt. `php artisan central:staff-domain` lists the active logins outside the
domain and `--apply` switches them off, audited; the last active administrator is kept, so
make the owner's @javaindo.org administrator first.

Staff logins in bulk: write a CSV on the server with the header `email,role,name,branches`
(role `finance`, `marketing`, `sales`, `purchasing`, `warehouse` or blank; branches as codes
separated by `|`, blank for the default branch; marketing always gets every branch), then
`php artisan central:import-staff staff.csv --dry-run` and the same without `--dry-run`. Each
login gets its own temporary password, printed once and changed at the first sign-in,
unless the CSV has a fifth `password` column (12 characters or more): then that password is
used as given and never printed. `--update-existing` sets the password (and role) of logins
that already exist from the file. An existing login is left as it is. Hand
the passwords over privately and delete the CSV.

The administrator chooses a password at the first sign-in. Then, in Preferences →
Restrictions, turn on **Administrators sign in with a second factor**; each
administrator sets up an authenticator app on their profile before anything else opens.
Launch Readiness (Settings) lists what is still open; `php artisan central:launch-check`
is the same list on the command line and exits 0 only when nothing is.

## 4. Caddy

`sudo bash deploy/caddy.sh <domain>` installs Caddy from its own signed repository (Ubuntu's
is too old for this Caddyfile) and `deploy/Caddyfile` with the domain filled in;
`provision.sh` and `harden.sh` run it. Run it again to update Caddy or after the Caddyfile
changed: the new file is checked first, the old one is kept in `/root/caddy-backup`, and the
monitor site stays. Caddy gets and renews the certificate. The application sends its own security headers (content policy,
frame and content-type rules, referrer policy, HSTS over HTTPS); nothing conflicting goes
in Caddy. `www.` gets its own certificate and a permanent redirect to the bare domain, so
point both `@` and `www` at the server.

PHP and the access log get the visitor's address from Caddy. A request from one of the
addresses in `deploy/cloudflare-ips.txt` is believed about who the visitor is; any other
request keeps its own address, whatever it claims. `tests/deploy/visitor-address.sh` proves
both on a real Caddy in CI.

## 5. Queue worker and scheduler

`deploy/supervisor/central-worker.conf`: two `queue:work redis` processes as `central`,
restarted by `php artisan queue:restart` on every deploy. The queue carries re-costing
batches, tax-invoice and invitation mails, debt notices and backups asked for from the
Operations screen. Every job is idempotent.

Cron, for `central`: `* * * * * cd /srv/central && php artisan schedule:run`. The
schedule, each entry once at a time and on one server (Redis holds the lock):

| When | What |
|---|---|
| every minute | the scheduler's heartbeat (the health check reads it) |
| hourly | `central:health --alert`: an alert per critical incident, re-armed on recovery |
| every 10 minutes | `central:security-watch --alert`: the Activity Log read for guessed passwords, a new address, rights moved, the segregation switch, the price brake, a changed receipt |
| 00:30 | `central:debt-notices` |
| 01:00 | `central:prune-carts` |
| 01:30 | `central:integrity --notify`: the books against their caches, and customer points, earned and used, against their documents, mailed while a drift stands |
| 02:15 | `central:backup`: dump, encrypt, store, verify, prune |
| 06:00 | `erp:recurring` |
| last day of the month 23:30 | `erp:depreciate` |

## 6. Backups

`php artisan central:backup` dumps the database with `pg_dump`, encrypts the dump and the
kept files under `storage/app/private` (price-list files, tax filings) with libsodium's
secretstream, writes both to `BACKUP_DISK`, reads every artefact back and decrypts it
before recording the run as verified, then prunes: 14 nightly copies and the first of
each month for 12 months, never the newest. The schedule runs it at 02:15; a failed run
is a failed row, shows on the Operations screen and turns the health check critical.

- The disk is the `s3` disk of `config/filesystems.php`: any S3-compatible bucket
  (Cloudflare R2, Backblaze B2, Wasabi, AWS) with `AWS_*` in `.env`. A local disk is not
  a backup of the machine it sits on; the health check says so.
- The key: `php artisan central:backup-key` prints one; put it in `.env` and in a second
  place off the server. Without it the backups are noise; changing it makes the earlier
  ones unreadable.
- Books and tax records are kept ten years: copy the monthly backups out of the bucket's
  retention before they are pruned, or set the bucket's own retention accordingly.

**The restore drill**, before launch and every quarter after:

```bash
sudo -u postgres createdb --owner=central central_restore
php artisan central:restore --into=central_restore --force      # the newest verified run
psql -U central central_restore -c 'select count(*) from sales_invoices'
sudo -u postgres dropdb central_restore
```

Then attest "Restore drilled" on Launch Readiness with the date. The live database is
restored only with `--force` and no `--into`; it must be empty or dropped first, since the
ledgers refuse truncation.

## 7. Updates

Pushing to the `production` branch runs the suite, then `deploy/deploy.sh` on the server
over SSH (`.github/workflows/deploy.yml`; secrets `DEPLOY_HOST`, `DEPLOY_USER`,
`DEPLOY_SSH_KEY`, `DEPLOY_KNOWN_HOSTS`; protect the `production` environment with a
required reviewer). By hand, as `central`:

```bash
cd /srv/central && bash deploy/deploy.sh
```

The script refuses to start with under 1 GB free, puts the maintenance page up, pulls
(and, when the pull changed `deploy.sh` itself, starts again on the new one), installs,
builds and checks the build, adopts a single-company database once (below) with the config
read afresh, migrates (migrations only ever add), relinks
`public/storage`, clears the cached config before rebuilding it, restarts the workers,
takes the maintenance page down and prints the launch check. On a failure it lifts the
maintenance page only when the code on disk can still serve.

An update that brings a new screen gives nobody but the administrators its rights, because the
access groups may have been changed since they were seeded. Apply the roles again, in each
company; the first line only shows what would change, rights changed by hand included:

```bash
php artisan central:reshape-groups --dry-run --in-company=<slug>
php artisan central:reshape-groups --in-company=<slug>
```

The update with customer points (Customer Points under Sales) is one of these. Points
themselves stay off until the Owner switches them on, on that screen; leave them off until
customers can use them.

### Several companies

Central keeps each company's books in a PostgreSQL schema of its own (`company_<slug>`);
the logins, sessions, queue and cache tables live once in the schema `shared`. A database
from before several companies keeps everything in `public`: the first deploy with this code
makes it the first company, Javaindo, with `php artisan central:adopt-companies --if-needed`
(in `deploy/deploy.sh`, before `migrate`). The command first takes a backup with
`central:backup`, then moves every table in one transaction, assigns every login to the
company and refuses a second run; `migrate` refuses a database that still needs it. If the
adoption fails (most often its backup), nothing is moved and the maintenance page stays up:
fix the cause and run `deploy/deploy.sh` again. To
rehearse it on a copy first, as `central` in `/srv/central`:

```bash
php artisan down --render="errors::503"
sudo -u postgres createdb --owner=central central_copy
php artisan central:restore --into=central_copy --force
git pull --ff-only && composer install --no-dev --optimize-autoloader
DB_DATABASE=central_copy php artisan central:adopt-companies --without-backup
DB_DATABASE=central_copy php artisan migrate --force
sudo -u postgres dropdb central_copy
bash deploy/deploy.sh
```

(The restore runs on the code still deployed; the deploy then adopts the live database.)

Then, with the Owner signed in, Company → Companies → New company adds each other company
(or `php artisan central:create-company <slug> --name="PT …"`), and its Staff tab assigns the
logins. Customers are shared: a new company starts with every customer of the home company and
the terms behind them, and every later change reaches every company. A company created before
customers were shared, or one that missed some, is brought level with `php artisan
central:share-customers --into=<slug>`; it refuses a company holding customers of its own. A company's files live under `storage/app/companies/<slug>/` and
`storage/app/public/companies/<slug>/` (the first company keeps today's folders); the nightly
backup archives every company's kept files and `central:restore --files` puts each back in its
own folder. Commands
take `--in-company=<slug>` (default: the home company); `php artisan central:each-company
"<command>"` runs one in every company. The cron entry for `schedule:run` stays as it is: it
runs each company's tasks, and the server's own (heartbeat, health sweep, nightly dump) and the
birthday mail once.

## 8. After every deploy

- `curl -sI https://erp.example.co.id/admin/login` shows `content-security-policy`,
  `strict-transport-security` and `x-frame-options`; `curl -sI https://erp.example.co.id/`
  shows two `content-security-policy` headers (the site's stricter one).
- A printed document opens (a signed link: it fails if `TRUSTED_PROXIES` is wrong).
- `php artisan central:health` is healthy; `php artisan queue:monitor redis:default`
  reports the queue drained.
- `composer audit` and `npm audit` are clean (CI runs both on every push).
  An advisory with no reachable fix is accepted by name, with its reason, under
  `config.audit.ignore` in `composer.json`; each entry says when it comes out.

## 9. When something is wrong

The Operations screen (Settings) shows the health checks, the backups, the integrity
findings and the last day of the security watch; `php artisan central:health` is the same
on the command line, exit 0, 1 or 2. The hourly sweep mails every active administrator
once per critical incident. An intrusion, or the suspicion of one, is
[BLUE-TEAM.md](BLUE-TEAM.md), section 6, not this list.

- **Redis down.** Sessions and the cache fail, the queue takes nothing, the alert cannot be
  throttled and so is sent anyway. `systemctl restart redis-server`; the workers reconnect.
- **Scheduler silent** (no heartbeat). `crontab -l -u central` must hold the `schedule:run`
  line; `php artisan schedule:run` by hand shows the error. Nothing nightly ran meanwhile:
  run `central:backup` and `central:integrity` by hand once it is back.
- **Backup failing.** The row's error says which step: `pg_dump` (the database password in
  `.env`), the disk (`AWS_*`, the bucket's policy), the key (`BACKUP_ENCRYPTION_KEY`), the
  read-back (the bucket accepted the write and lost it). Nothing is pruned while the run
  fails.
- **Failed jobs.** `php artisan queue:failed`, then `queue:retry <id>` once the cause is
  fixed; every job is idempotent.
- **Integrity drift.** `php artisan central:integrity` names the row and the difference.
  Find the document that caused it (the activity log, the postings) before touching any
  number; the caches are rebuilt by re-posting the document, never by hand. A line on an
  invoice's customer points is put right the same way: re-posting the invoice or one of its
  receipts works its points out again. A line that names a return is put right by
  saving the return again, and one that names an order by saving one of its invoices again: that
  works out what points pay and what the order may keep. An order without an invoice waits for
  approval again once it is changed; type the right number of points on it then.
- **Vite manifest missing** (every page a 500 after a deploy). The build died, usually out
  of memory: `NODE_OPTIONS=--max-old-space-size=1024 npm run build`, then `php artisan
  optimize && php artisan up`.
- **"Target class [config] does not exist".** A truncated config cache from a deploy
  killed halfway: `rm -f bootstrap/cache/config.php` and run `php artisan optimize` again.
- **A stack trace on a public page.** `APP_ENV` or `APP_DEBUG` is wrong; fix `.env` and
  `php artisan config:cache`.
- **Locked out by CrowdSec** (SSH or the site refuses your address after a few wrong
  passwords). From another address or the Hostinger console:
  `sudo cscli decisions delete --ip <your address>`; then put the address in
  `ADMIN_IP` and run `harden.sh` again so it is whitelisted.
- **Locked out of SSH after `harden.sh`.** You connected as root, or your key has since gone
  from `/home/central/.ssh/authorized_keys`. In the Hostinger console (or its emergency mode,
  should the console ask for an SSH sign-in too), move `00-central.conf` out of
  `/etc/ssh/sshd_config.d/`, move `/root/sshd-backup/50-cloud-init.conf` back into it and
  `systemctl restart ssh`: passwords work again while you fix the key. Then
  `sudo bash deploy/ssh-lock.sh <domain>` locks it again.
- **A script stops at `apt-get update`.** One of the package sources does not answer or has
  changed; the last lines name it. Put that source right in `/etc/apt/sources.list.d/`, then
  run the script again: it continues.
- **Grafana unreachable.** `docker compose -f deploy/monitoring/docker-compose.yml ps`
  (all seven up), `curl -u <monitor-user> https://monitor.<domain>/api/health`, and the
  Caddy log `/var/log/caddy/monitor.log`. Grafana listens on `127.0.0.1:3000` only; it is
  reached through Caddy or not at all.

## 10. Hardening and monitoring

`deploy/harden.sh` and `deploy/monitoring/` are the defence of the box: keys-only SSH,
automatic security updates, auditd on the files that decide access, CrowdSec banning
password guessers at the firewall (from the sshd journal, Caddy's log and Central's own
security log), and Grafana, Loki, Prometheus and Alloy on the same server, on loopback,
reached through Caddy at `monitor.<domain>`. What is watched, where the alerts go, the
monthly and quarterly checklists and the incident procedure are in
[BLUE-TEAM.md](BLUE-TEAM.md); the apply order is its section 3.

## 11. Cloudflare in front of the site

Cloudflare's Free plan takes floods before they reach the server and asks whoever opens a
sign-in page for proof of a person. Everything then passes through Cloudflare, which opens
the encryption to do it, so the privacy policy must say so first. The order below changes
nothing for visitors until step 5, and step 5 is undone with one click.

1. **The server.** `cd /srv/central && sudo bash deploy/caddy.sh <domain>`. From now on Caddy
   knows a visitor who comes through Cloudflare by their own address. Without this the
   sign-in limits and the Activity Log would see Cloudflare's address for everyone.
2. **The privacy policy.** Website → Legal: switch on **Cloudflare in front of the site**,
   raise the version and the date, have it read by whoever answers for it, and tell the
   registered customers by email, as the policy itself promises.
3. **The DNS, without the proxy.** At Cloudflare, as the company: add the domain, Free plan.
   Compare every record it found with the ones at the present DNS host, the mail records
   (MX, SPF, DKIM, DMARC) above all, and set every record to **DNS only** (grey cloud).
   Switch DNSSEC off at the registrar if it is on. Then change the nameservers at the
   registrar. Once Cloudflare calls the domain active, send a mail to and from the domain.
4. **The settings at Cloudflare**, while the proxy is still off:
   - SSL/TLS → **Full (strict)**. Leave "Always Use HTTPS" off: Caddy redirects, and the
     renewal of its certificate needs port 80.
   - Security → Settings: **Email Address Obfuscation** off (it rewrites the addresses on
     every page, the panel's included) and **Bot Fight Mode** off (the content policy blocks
     its script, and it cannot leave a page out).
   - Web Analytics: the automatic setup off. The policy promises no analytics.
   - Security → Security rules, a custom rule with the action **Managed Challenge**:

     ```
     (http.request.uri.path in {"/admin/login" "/portal/login"}) or (starts_with(http.request.uri.path, "/portal/password-reset"))
     ```

     Nothing else is challenged: search engines read the public site, and the panel's own
     requests in the background could not answer a challenge.
5. **The proxy on** (orange cloud) for `@`, `www` and, when there is one, `monitor`. Never
   for the mail records. Then `sudo bash deploy/cloudflare.sh check`, until nothing says
   `NO`, and sign in to the panel and the portal; the Activity Log shows your own address.
   Trouble: back to DNS only, and look.
6. **The door behind it**, after a few quiet days: `sudo bash deploy/cloudflare.sh close`.
   The web ports then answer Cloudflare only, so nobody goes around it. It refuses while a
   name of the site does not answer through Cloudflare. `sudo bash deploy/cloudflare.sh open`
   undoes it, and comes **before** the proxy is ever switched off.

What changes with it:

- **SSH and the deploy workflow** use the server's own address, no longer the domain:
  Cloudflare passes web traffic only. Set `DEPLOY_HOST` and `DEPLOY_KNOWN_HOSTS` accordingly.
- **CrowdSec** still bans at the firewall, which now stops SSH guessers only: a web visitor
  arrives from Cloudflare's address. Block a web visitor at Cloudflare (Security → Security
  rules, IP address). Filament's limit of five sign-ins a minute goes by the visitor's own
  address and stays.
- **During an attack**, switch on Under Attack Mode at Cloudflare: every visitor is then
  checked. Switch it off afterwards.
- **Each month**, `sudo bash deploy/cloudflare.sh check` also compares
  `deploy/cloudflare-ips.txt` with the list Cloudflare publishes. When it changed: update the
  file, deploy, then `caddy.sh` and `cloudflare.sh close` again.
