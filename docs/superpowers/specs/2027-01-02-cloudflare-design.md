# Cloudflare in front of the site

## Why

The Owner wants the check for bots that visitors know from Cloudflare, and some protection
against a flood of traffic. Today a password guesser is slowed by Filament and banned by
CrowdSec; nothing asks for proof of a person, and a flood reaches the server.

## Decisions

- **Cloudflare itself, on the Free plan**, chosen by the Owner over a check of our own on the
  sign-in pages (no help against floods) and over Cloudflare's widget on our pages (a script
  from a third party, which the project does not load).
- **Only the sign-in pages are challenged** (`/admin/login`, `/portal/login`, the portal's
  password reset), by one rule at Cloudflare. Nothing is added to our pages.
- **Caddy decides who the visitor is.** It believes `Cf-Connecting-Ip` from Cloudflare's
  published addresses only, and hands PHP the result as `REMOTE_ADDR`. `TRUSTED_PROXIES`
  stays as it is, and no other part of the system has to know about Cloudflare.
- **Caddy comes from its own repository.** Trusted proxies and the visitor's address in the
  access log need a newer Caddy than Ubuntu 24.04 ships. One script, `deploy/caddy.sh`,
  installs and updates it and writes the Caddyfile; `provision.sh` and `harden.sh` call it.
- **The web ports are closed to everyone but Cloudflare last, by hand**
  (`deploy/cloudflare.sh close`), and only when every name of the site answers through
  Cloudflare. `open` undoes it.
- **CrowdSec's bans do not follow web visitors behind Cloudflare.** The firewall sees only
  Cloudflare. The check on the sign-in pages and Filament's limit cover the guesser; a
  bouncer that bans at Cloudflare would need a Cloudflare key on the server and is left out.
- **The privacy policy tells the truth on both days.** A switch on the Website screen, off to
  start with, adds Cloudflare as a processor, the traffic that may pass abroad and the
  cookie. The Owner switches it on before the site moves.

## Done means

`deploy/cloudflare.sh check` says what is right and what is not, without changing anything;
CI proves on a real Caddy that a false claim about the address is not believed and a true one
reaches PHP and the access log; the order of the move is in `docs/DEPLOY.md`, section 11.
