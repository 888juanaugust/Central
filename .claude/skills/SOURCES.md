# Third-party skills

The design skills were copied by hand on 2026-10-07 from the repositories below, skill
folders only; no installer was run. Each folder keeps its own licence. To update one, copy
the folder again from a newer commit, read the diff, and change the commit here. The three
framework skills came from Composer packages; see Framework skills below.

| Skills | Repository | Commit | Licence |
|---|---|---|---|
| `impeccable` | [pbakaus/impeccable](https://github.com/pbakaus/impeccable), its `.claude/skills/impeccable` | `bbcb29d9dee6c94915d760bcfc36818ad5be66ad` | Apache 2.0 (`LICENSE`, `NOTICE.md`) |
| `transitions-dev`, `transitions-polish` | [jakubantalik/transitions.dev](https://github.com/jakubantalik/transitions.dev), its `skills/` | `ddf17a82e11e5a5230e2ead99e0c949c9377be83` | Transitions.dev licence (`LICENSE.txt`): use in your own products; no redistribution as a competing library |
| `gsap-core`, `gsap-timeline`, `gsap-scrolltrigger`, `gsap-plugins`, `gsap-utils`, `gsap-react`, `gsap-frameworks`, `gsap-performance` | [greensock/gsap-skills](https://github.com/greensock/gsap-skills), its `skills/` | `aed9cfd3277740755f6bfc1155c7aa645403b760` | MIT (`LICENSE`) |
| `make-interfaces-feel-better` | [jakubkrehel/make-interfaces-feel-better](https://github.com/jakubkrehel/make-interfaces-feel-better), its `skills/` | `35545ea1512ad59fa463e6b1f95ca9c052981fe6` | MIT (`LICENSE`) |

## Framework skills

Written on 2026-12-20 from the Composer packages in `vendor/`, by the skill writer of
Laravel Boost (a development dependency), so they match the versions the app runs. Text
only. The packages are MIT (`vendor/<package>/LICENSE.md`); the folders carry no licence
file of their own.

| Skill | Package | Version, commit | From |
|---|---|---|---|
| `filament-development` | [filament/filament](https://github.com/filamentphp/filament) | v5.12.6, `77e173a12be7f1c2264bc057295a41ba91ad5b4f` | `resources/boost/skills/filament-development` |
| `livewire-development` | [laravel/boost](https://github.com/laravel/boost) | v2.11.2, `df11f33496bb31fb6b452eb78550941c9208a3fc` | `.ai/livewire/4/skill/livewire-development` (a Blade template, rendered) |
| `tailwindcss-development` | [laravel/boost](https://github.com/laravel/boost) | v2.11.2, `df11f33496bb31fb6b452eb78550941c9208a3fc` | `.ai/tailwindcss/4/skill/tailwindcss-development` |

`php artisan boost:install` was run with `--skills` only: it wrote no guidelines into
`CLAUDE.md` and no MCP configuration, and the other skills it offered (deployment, generic
Laravel and testing advice) and its `boost.json` were removed. To update a skill after a
major upgrade of its package, write it again with `Laravel\Boost\Install\SkillWriter` from
the path above, read the diff, and change the version here. Where a skill and `CLAUDE.md`
disagree (the skills show Pest tests and Tailwind's `dark:` colours; this project tests
with PHPUnit and styles with its own tokens), `CLAUDE.md` wins.

## Local changes

- `gsap-plugins/SKILL.md`: one adjective in the Flip `simple` row is reworded so the
  footprint test passes ("less precise").

## What runs

Only `impeccable` runs code. Its commands call `impeccable/scripts/impeccable`, a shell
launcher that downloads a pinned engine binary (`scripts/VERSION`) from the project's
GitHub releases on first use, checks it against the release's `.sha256` file, caches it in
`~/.impeccable/` and runs it. The engine checks impeccable.style for updates once a day and
sends an anonymous ping when a design direction is chosen. `.claude/settings.json` turns
both off (`DO_NOT_TRACK`, `IMPECCABLE_NO_TELEMETRY`, `IMPECCABLE_NO_UPDATE_CHECK`). Its
editor hooks are not installed. The other skills are text only.
