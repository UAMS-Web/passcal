# PassCal

A calendar system for UAMS, replacing the LiveWhale Calendar at calendar.uams.edu.
Feature parity with LiveWhale, a LiveWhale-compatible feed/widget layer (existing
WordPress embeds keep working), Statamic integration, Microsoft Outlook sync, and a
hard WCAG 2.2 AA publishing gate.

- **Plan & decision log:** [PLAN.md](PLAN.md)
- **LiveWhale schema notes:** [docs/livewhale-schema.md](docs/livewhale-schema.md)

## Stack

Laravel (PHP 8.4, served by Herd at `http://passcal.test`), MySQL. Recurrence is
RFC 5545 RRULE-based (`rlanvin/php-rrule`) with a materialized `event_instances`
table as the query/feed surface — mirroring LiveWhale's occurrence model.

## Local setup

```sh
composer install
cp .env.example .env && php artisan key:generate   # then set DB_* (see .env notes)
mysql -u root -e "CREATE DATABASE passcal"
php artisan migrate
```

### Importing the LiveWhale backup

The importer reads a restored LiveWhale MySQL backup over the `livewhale` DB
connection (database `lwcal_uams`, configurable via `LIVEWHALE_DB_DATABASE`):

```sh
tar -xzf livewhale_data.sql.tar.gz --strip-components=6
mysql -u root -e "CREATE DATABASE lwcal_uams"
mysql -u root lwcal_uams < livewhale_data.sql

php artisan passcal:import-livewhale --fresh   # full import
php artisan passcal:validate-import            # prove the round-trip
```

The importer is idempotent (upserts keyed on LiveWhale ids) so it can re-run
against fresher backups for shadow-mode syncing. Key behaviors:

- **Recurring events**: LiveWhale stores one row per occurrence (series share an
  `eid` hash) with the rule fields replicated on every row. The importer
  reconstructs an RRULE per series and verifies its expansion reproduces the
  source rows exactly. Series with editor-deleted occurrences become
  RRULE + EXDATEs; series that fit no clean rule fall back to explicit RDATE
  lists. Instances are always written verbatim from source rows, so data
  fidelity never depends on the rule being right — `passcal:validate-import`
  proves the round-trip for every event.
- **Widgets keep their LiveWhale ids** — the UAMS WordPress theme references
  saved widgets by numeric id (`blocks/livewhale.php`), so ids must survive.
- **Timezones**: dump datetimes are UTC; recurrence math happens in each event's
  local timezone (wall-clock semantics across DST), storage is UTC.
- Imported events get `a11y_status = legacy` — audited but not blocked, per the
  accessibility-gate policy in PLAN.md §6 (new/edited events get the hard block).
- Passwords don't migrate; imported users get random hashes (reset at onboarding,
  Entra ID SSO planned).

### Other commands

```sh
php artisan passcal:harvest-images   # download originals from the live site (not in the SQL dump)
php artisan passcal:a11y-audit       # WCAG content audit + remediation report (--upcoming-only)
php artisan passcal:sync-calendars   # sync linked ICS/Outlook calendars (also scheduled hourly)
php artisan passcal:cutover-check    # cutover readiness incl. live-parity sampling
php artisan passcal:dev-user         # local dev admin (dev@passcal.test)
```

## Integrations

- **Linked calendars**: ICS feeds (live now — the 3 Google calendars imported
  from LiveWhale sync hourly) and Microsoft Graph/Outlook (code-ready; activates
  when `PASSCAL_GRAPH_*` env vars are set — see `config/passcal.php` for the
  Entra app-registration steps for UAMS IT). Synced events pass through the same
  WCAG hard block: failures queue as `pending` with reports instead of publishing.
- **Statamic**: `packages/statamic-passcal` provides a server-rendered
  `{{ passcal:events group="..." tag="..." max="5" }}` tag (cached, degrades to
  empty on outage). Install via a path/VCS composer repo; set `PASSCAL_BASE_URL`.
- **Entra ID SSO**: `/auth/microsoft` (Socialite), off until `PASSCAL_SSO_ENABLED=true`
  plus the shared Graph credentials. Matches imported users by email/username.
- **Roles**: editor / publisher / curator / admin, group-scoped (imported from
  LiveWhale). Publishing requires publisher+ and always passes the a11y gate.
- **RSVP**: capacity, waitlist with FIFO auto-promotion, confirmation email with
  ICS attachment, cancel links; managed (with CSV export) in the admin.
- **Sharing**: suggest events to other groups; accept as linked (auto-synced)
  or independent copies.
- **Public submissions**: `/submit` feeds moderated pending events to group
  publishers with the a11y report pre-attached.

## What works today

- **LiveWhale-compatible feeds**: `/live/json/events/...`, `/live/json/v2/events/...`
  (meta/links envelope, pagination, `response_fields` groups), `/live/ical/events/...`,
  `/live/rss/events/...` with the chainable filter grammar (group, tag, category,
  audience, start_date, end_date, only_starred, search, max, …). Both JSON shapes
  mirror the live calendar.uams.edu output field-for-field.
- **Widget embed**: the exact snippet the uams-2020 WordPress theme emits works
  against PassCal — `lwcw.js` served at the hardcoded path, saved widget ids
  resolved from the import, `lw_*` markup the theme already styles.
- **Images**: harvested originals served at LiveWhale-style `/live/image/...` URLs.
- **WCAG 2.2 AA publishing gate** (hard block, no override): alt text, heading
  structure, link text, tables, inline color, media captions. Runs on every save
  and publish in the admin; `passcal:a11y-audit` reports on imported content.
- **Admin**: Filament panel at `/admin` (events, groups, places, tags, types,
  widgets, users) with publish/re-check actions routed through the gate.
- **Public pages**: accessible server-rendered event list (group/type/audience/
  date/search filters), month-grid view, event detail, per-group calendars, and
  subscribe links (Google/Outlook/iCal/RSS) — URL scheme matches LiveWhale's, so
  old event links survive hostname takeover. **pa11y-ci (WCAG2AA, axe+htmlcs)
  passes all pages with zero errors** and runs as a blocking CI job.
- **Embed verified end-to-end**: `node tests/embed/verify-embed.mjs` loads the
  exact markup the uams-2020 WordPress block emits in headless Chrome and proves
  events inject from PassCal with the theme's CSS selectors matching.

## Tests

The suite runs on Pest (PHPUnit remains the engine). Either entry point works:

```sh
vendor/bin/pest
php artisan test
```


## Local CI

```bash
node .claude/skills/local-ci/local-ci.mjs --dry-run
node .claude/skills/local-ci/local-ci.mjs --all
```

The runner runs the same checks locally, before a push. The gate is the `CI` workflow on the pull request, which calls the shared chain in `UAMS-Web/uams-ci-workflows`.
