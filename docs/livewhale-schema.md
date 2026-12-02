# LiveWhale Database Schema Notes (Phase 0)

Source: `livewhale_data.sql.tar.gz` — MySQL 8.0 dump of `lwcal_uams` from
`lwc3-prod...rds.amazonaws.com` (LiveWhale's own AWS RDS), 739 MB uncompressed,
60 tables, all prefixed `livewhale_`, mostly utf8mb3 charset.
Full DDL extracted to `schema.sql` (repo root). Restored locally to MySQL db `lwcal_uams`.

## Architectural patterns

- **Polymorphic joins via `*2any` tables**: `(id1, id2, type)` where `id1` = the
  owning record (tag, category, image, place, file, url…), `id2` = target record id,
  `type` = target table name (e.g. `'events'`). Tables: `events2any`, `tags2any`,
  `events_categories2any`, `images2any`, `places2any`, `files2any`, `galleries2any`,
  `urls2any`. `events2any` adds a `position` column (ordering).
- **Key-value side tables**: `custom_data (type, pid, name, value, is_public)` for
  custom fields on any record; `users_settings (uid, name, value)` — user roles and
  per-user prefs live here, NOT in `users`; `groups_settings` likewise; `config` for
  global settings (incl. RSVP custom field definitions, presumably).
- **Slugs**: `slugs (type, pid, slug, archive_id, is_customized)` — URL slugs per
  record; needed for URL-preserving cutover.
- **Soft lifecycle**: `status`, `visibility`, `is_archived`, `is_draft`/`draft_parent`/
  `draft_approval`, `golive` (scheduled publish), plus a `trash` table and
  `revisions`/`autosaves` tables.

## Key tables

### `livewhale_events` (20,980 rows live; AUTO_INCREMENT ≈ 1,492,058)
**Warning: storage model (verified): one row per OCCURRENCE, not per series.** Recurring
events are pre-expanded; all occurrences of a series share an `eid` (md5 hash) and
carry identical copies of the `repeats*` rule fields. Live data: 6,730 one-off events
+ 13,001 occurrence rows across 975 series. Importer strategy: `GROUP BY eid`, read
the rule from any row, build the RRULE, then validate our expansion reproduces the
exact row set (the dump is self-validating). 347 occurrence rows have `is_canceled=1`
→ EXDATE/cancelled-override exceptions. `has_customized_*` per-occurrence overrides:
unused at UAMS.

- Recurrence fields, **decoded against live data** (`repeats` char code):
  | code | meaning | params | series |
  |---|---|---|---|
  | 1 | daily | `repeats_every` = interval (≤30) | 167 |
  | 2 | weekly | `repeats_on` = weekday list "1,2,6,7"; `repeats_every` | 419 |
  | 3 | monthly | `repeats_by`: 1 = by month-day, 2 = by weekday-position; `repeats_every` | 159 |
  | 4 | every weekday (Mon–Fri) | — | 75 |
  | 5 | Mon/Wed/Fri | — | 31 |
  | 6 | Tue/Thu | — | 48 |
  | 7 | yearly | `repeats_every` | 76 |
  Plus `repeats_from`/`repeats_until`/`repeats_occurrences` (bounds). All map
  directly to RFC 5545 RRULE (`FREQ` + `INTERVAL` + `BYDAY`/`BYMONTHDAY`/`BYSETPOS`).
- Identity/lineage: `gid` (group), `parent` (linked-copy lineage for shared events),
  `eid` varchar(32) (external id, e.g. from subscriptions), `suggested`,
  `subscription_id`/`subscription_pid`/`subscription_hash` (provenance from linked
  calendars).
- Content: `title`, `summary`, `description`, `url`, `location` (free text — places
  link via `places2any`), `contact_info`, `cost`/`cost_type`, online fields
  (`is_online`, `online_type`, `online_url`, `online_button_label`,
  `online_instructions`), `is_all_day`, `is_multi_day`, `timezone`, `date_dt`/`date2_dt`.
- Flags: `is_starred`, `is_shared`, `is_canceled`, `is_archived`, `is_draft`, `views`.
- Registration: full column set (limits, open/close, waitlist, reminder/followup
  texts, `is_paid`/`payment_price`/`payment_method`).
- `has_customized_*` flags: marks where a linked copy diverged from its parent.

### `livewhale_groups` (AI=98 → ~65 active + deleted)
`fullname`, `fullname_public`, `directory` (URL segment), `timezone`, `modules`,
social handles, `use_gid`, `is_excluded`. Group settings in `groups_settings`.

### `livewhale_users` (AI=184)
`username` (unique), `password` (hash), `email`, names, `gid` (primary group),
`switch_groups` (varchar(5000) — multi-group membership list). **No role column** —
roles/permissions live in `users_settings`. Passwords won't migrate usably (unknown
hash + our local-auth-then-SSO plan) → plan password resets at onboarding.

### `livewhale_widgets` (123 rows, all type `events`) — the WP-critical table
`id` (the number WordPress references!), `gid`, `title`, `name`, `type`,
`args` = **PHP-serialized settings array** (e.g. `a:1:{s:3:"max";s:1:"5";}` — keys
mirror feed filter params: max, group, tag, …), `syntax` = XML widget definition
(`<widget type="events"><arg id="...">...</arg></widget>`). Both trivially
parseable. Import preserving `id` verbatim.

### `livewhale_places` (AI ≈ 1,700,239, a very large id space)
`title`, `latitude`/`longitude`, `is_preset` (true saved Places vs per-event ad-hoc
rows), `requires_reservation`. The huge id space ⇒ LiveWhale appears to create a
place row per event-location usage; import strategy: migrate `is_preset` places as
PassCal Places, dedupe/inline the rest. Linked to events via `places2any`.

### `livewhale_events_categories` (AI=18) + `events_categories2any`
`title`, `type` tinyint — **`type` distinguishes the dimension** (event type vs
Audience vs Campus). Decode the tinyint→dimension mapping after restore.

### `livewhale_tags` (AI=319) + `tags2any`
`title`, `gid` (NULL ⇒ global tag), `is_starred`.

### `livewhale_images` (AI=782)
`filename`, `extension`, `alt` (varchar(140)), `caption`, `credit`, `is_decoration`
(decorative flag — maps to our a11y model), `hash`. Linked via `images2any`.
**Warning:** The dump contains DB rows only — **image binaries live on the LiveWhale filesystem**;
harvest originals via the live site (`/live/image/...` URLs) before decommission.

### `livewhale_events_subscriptions` (AI=120) — "linked calendars"
External ICS feeds synced into groups: `url`, `last_refreshed`, `content_hash`,
`use_external`, `keep_past`, plus default-value columns mirroring events (cost,
registration, online…). These become PassCal `LinkedCalendar` records — and tell us
which groups already depend on external feeds (relevant to Graph sync priorities).

### `livewhale_events_registrations` (AI=1071)
Historical RSVP rows exist (~1k id space) even though current/future events have
none. `custom_fields` text column (serialized). Decide: migrate as archive or drop.
**Discuss:** — recommend importing into an archive table, cheap to keep.

### Supporting tables (mostly skippable for import)
`activity` (audit log), `auth_tokens`, `autosaves`, `revisions`, `editing_sessions`,
`db_profiler`, `search`/`search_data` (rebuildable), `widget_cache`, `scheduler`,
`messages`, `bulletins`, `blurbs*`, `galleries*`, `files*`, `urls*` (link manager),
`urls_shortened`, `public_submissions`/`public_submitters` (submission-form data —
**do** inspect), `payments_orders`/`payments_settings` (confirmed unused — verify
empty), `missions`, `modules`, `hosts`, `languages_fields`, `ingredients_*` (theme
ingredient versioning), `images_collections`, `resource_*`, `feeds`/`feeds_rate_limits`.

## Verified row counts (live data)

| table | rows | notes |
|---|---|---|
| events | 20,980 | 6,730 one-offs + 13,001 occurrences in 975 series (`eid`-grouped); 347 canceled occurrences |
| groups | 86 | |
| users | 96 | roles in `users_settings` (core_edit/publish/admin/approval/curator-style flags) |
| widgets | 123 | all type `events`; PHP-serialized `args` + XML `syntax` |
| places | 1,589,762 | **only 86 `is_preset=1`** — the rest are per-event ad-hoc rows; dedupe/inline on import |
| tags | 197 | |
| events_categories | 16 | type 1 = Event Types (12), type 2 = Audience (4); no Campus rows |
| images | 768 | binaries NOT in dump — harvest from live site |
| events_registrations | 1,037 | historical RSVP data exists; import as archive (**discuss**) |
| events_subscriptions | 41 | **38 are vestigial**: webcal URLs to `cal.uams.edu` (legacy WP all-in-one-event-calendar exports; that host now 301s to calendar.uams.edu itself — dead, though still polled hourly). Only 3 real: Google Calendar ICS feeds (Community Outreach, UAMS ENT, Mammovan). Migrate those 3; drop the rest. |
| public_submissions | 0 | submission form unused |
| payments_orders | 0 | payments confirmed empty (D8) |

## Import-relevant conclusions

1. **Recurrence**: occurrences are pre-expanded but rule fields ride on every row —
   group by `eid`, reconstruct RRULE (decoder table above), validate expansion against
   the dump's own row set, then against live `/live/json/events` feeds. Canceled
   occurrences → EXDATEs/overrides.
2. **Widget IDs preserve trivially** — keep `id`; parse PHP-serialized `args` + XML `syntax`.
3. **Roles decode** from `users_settings` permission flags; passwords don't migrate (resets at onboarding).
4. **Places**: import the 86 presets as PassCal Places; dedupe/inline the 1.59M ad-hoc rows by (title, lat, long).
5. **Category dimensions**: `events_categories.type` 1=Event Type, 2=Audience.
6. **Image binaries are NOT in the dump** — harvest originals from live site before decommission.
7. **Slugs table drives URL preservation.**
8. DB flavor: **MySQL 8** (settles Postgres-vs-MySQL pragmatically — **Discuss:** still our
   choice for PassCal's own schema; importing from MySQL doesn't bind us).

## Remaining inspection items
- [ ] Inspect `config` (RSVP custom-field defs, global settings)
- [x] Inventory the 41 `events_subscriptions` URLs → 38 dead ai1ec leftovers, 3 live Google ICS; zero Outlook (Graph sync is green-field)
- [ ] Decode `users_settings` role-flag semantics fully (core_approval vs core_admin vs core_groups)
- [ ] Cutover note: `cal.uams.edu` DNS also resolves into the calendar (301 → calendar.uams.edu) — include in hostname-takeover plan
- [ ] Map the 123 widgets to which are actually referenced by WP pages (ask web team / scan WP DB)
