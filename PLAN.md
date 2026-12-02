# PassCal — Project Plan

**Goal:** Build PassCal, a calendar system with feature parity with LiveWhale Calendar, able to import the UAMS LiveWhale instance (calendar.uams.edu), integrate with the existing WordPress widget and with Statamic, sync with Microsoft Outlook, and enforce WCAG 2.2 AA as a hard publishing gate.

**Status:** Draft v0.3 — 2026-06-12. Remaining decision points marked **🔶 DISCUSS**.

## Decisions made (2026-06-12)

| # | Decision |
|---|---|
| D1 | **Ship the LiveWhale-compatible feed layer** (`/live/{json\|rss\|ical\|csv}/events/...` grammar + v1 field names + `lwcw.js`-compatible widget script) alongside a clean internal API. |
| D2 | **Admin access to the LiveWhale instance is available** (to be confirmed hands-on) — migration scope includes users, drafts, saved widget definitions, RSVP history, submission configs, not just public-feed data. |
| D3 | The WP integration is the **standard `lwcw` embed in the uams-2020 theme** (verified in source — see §4b). No SSO currently exists at UAMS for the calendar; plan local auth first, Entra ID later (§4e). |
| D4 | **A11y gate is a hard block with no override.** Automatable checks are objective and fixable; an override path becomes the default path. |
| D5 | **Microsoft 365/Outlook import & sync** is in scope (UAMS is a Microsoft campus) — via Microsoft Graph (§4d). |
| D6 | **PassCal takes over `calendar.uams.edu` at cutover.** Existing WP embeds and feed consumers need zero changes. |
| D7 | **LiveWhale backups exportable in SQL or XML** — the SQL dump becomes the importer's primary source (§5); public feeds become the validation oracle. |
| D8 | **Payments are not used** — confirmed out of scope. |
| D9 | **The 6 RSVP-enabled events have zero registrations** — RSVP confirmed tier 2 with no migration-history burden. |

---

## 1. What we're replacing (findings from calendar.uams.edu + LiveWhale docs)

UAMS runs **LiveWhale 2.12.0** with roughly 65 group calendars. Verified facts that shape this plan:

- **Feeds are the integration surface.** Unauthenticated, read-only feeds at
  `/live/{json|rss|ical|csv}/events/` with chainable filter segments
  (`/group/X/`, `/tag/X/`, `/category/X/`, `/start_date/.../`, `/only_starred/true/`,
  `/max/N/`, etc.), plus a paginated JSON v2 at `/live/json/v2/events`.
  Single events at `/live/events/{id}@JSON`.
- **The WordPress widget is a script embed, not an iframe** — verified in the
  uams-2020 theme source (§4b). It references a **saved LiveWhale widget by numeric
  ID**; all filtering lives in LiveWhale's widget builder, none in WordPress.
- **Actual UAMS usage profile** (sample of next 1,000 event instances): 85% recurring
  events, 63% have locations, 19% have images, only 6 use registration, 39 starred.
  Filters in use: 12 event types, an Audience dimension (Faculty/Parents/Staff/Students),
  42 tags. Heaviest groups: UAMS Days, Schmieding Center, Brain Injury Program,
  Get Healthy UAMS, Regional Campuses.
- **Event JSON fields** (v1) include: id, gid/group_title, title, url, start/end in four
  date formats, is_all_day, repeats/repeats_until/parent (recurrence pre-expanded into
  instances), is_starred, is_canceled, online fields (is_online, online_url,
  online_instructions…), summary/description (HTML fragments), contact_info, cost,
  location + lat/long + location_id, thumbnail (+ ready-made `<picture>` markup,
  caption), registration fields (limits, waitlist, rsvp totals, custom RSVP fields —
  PHP-serialized), event_types[] + per-dimension arrays, tags[]/tags_global[],
  last_modified.
- **LiveWhale's documented a11y posture** is WCAG 2.2 AA for its core UI and default
  front-end; alt text required at upload; decorative-image flag. Notably it does **not**
  gate event publication on accessibility — that requirement is PassCal-specific and a
  genuine differentiator.
- **Native email digests don't exist** in their version (subscribe = iCal/RSS/Google/
  Outlook links only). Possible PassCal differentiator, out of scope for v1.

---

## 2. Product scope — feature parity matrix

### Parity tier 1 — required for launch (UAMS demonstrably depends on these)
| Feature | Notes |
|---|---|
| Groups (calendars) | Primary org unit; content owned by group, not user. Each group gets its own calendar page. Main calendar aggregates all. |
| Events | Title, description (rich text), start/end, all-day, timezone, cost, contact info, images w/ captions, online/hybrid fields, cancelled state, featured/starred flag. |
| Recurrence | Daily/weekly/monthly/yearly with refinements ("every weekday"), end dates. 85% of UAMS events recur — this must be rock solid. |
| Event types + extra category dimensions | Admin-controlled types; configurable extra dimensions (UAMS: Audience, Campus). |
| Tags | Group-local and global; starred tags. |
| Places | Reusable locations with address, lat/long, map display. |
| Public calendar front-end | Month/list views, filtering by group/type/audience/tag/date, search, event detail pages, add-to-calendar, subscribe links (iCal/RSS/Google/Outlook). |
| Feeds | JSON, RSS, iCal, CSV with the LiveWhale-compatible URL grammar (D1). |
| **Saved widgets + embed script** | `lwcw.js`-compatible loader serving `format=html` output for saved widget configs, **resolvable by their existing LiveWhale widget IDs** (the WP theme references widgets only by ID — see §4b). Widget definitions migrate via admin access (D2). Promoted from tier 2 because the WP integration depends on it. |
| Roles & permissions | Editor / Publisher / Curator / Admin, scoped by group membership. Local auth at launch (D3); Entra ID SSO fast-follow (§4e). |
| Importer | Full migration from calendar.uams.edu, admin-assisted (see §5). |

### Parity tier 2 — full LiveWhale parity + Microsoft integration, phased after launch
| Feature | Notes |
|---|---|
| Registration/RSVP | Capacity, waitlist + auto-promotion, custom fields, confirmation/reminder emails, CSV export, attendance tracking. Only 6/1000 UAMS events use it — don't block launch, but the data model reserves room and history migrates (D2). |
| **Microsoft 365 / Outlook sync** (D5) | Linked calendars backed by Microsoft Graph: sync departmental/shared Outlook calendars into PassCal groups with delta sync + change-notification webhooks. See §4d. |
| Linked external calendars (ICS) | Generic ICS auto-sync (Google, 25Live, etc.) with field mapping — same `LinkedCalendar` abstraction as Graph, different provider. |
| Event sharing/suggestion between groups | Shared flag, suggest-to-group, linked (synced) copies vs independent copies. |
| Public event submission form | Moderated community submissions with routing + notifications. |
| Widget builder admin UI | Editors create *new* saved widgets. (Tier 1 only needs existing IDs to resolve and render.) |
| CSV/ICS import (self-serve) | Beyond the one-time LiveWhale migration. |
| Entra ID SSO | §4e. |

### Deliberately out of scope for v1 🔶 DISCUSS
- Email digests/newsletters (LiveWhale doesn't have them either; candidate v2 differentiator).
- News/profiles/galleries content types (calendar only).
- Payments for registration (UAMS theme loads a payments script — confirm via admin access whether used).
- AI title/summary suggestions, analytics dashboards.

---

## 3. Architecture

### Standalone Laravel application, API-first
PassCal as its own Laravel app (this repo, served by Herd at `passcal.test`), owning the
database, admin UI, public calendar front-end, feeds, and widget script. WordPress and
Statamic are *consumers*, not hosts — it must serve two CMSes today and any future
site, and the embed model matches editors' existing LiveWhale mental model.

### Proposed stack
- **Laravel 12** (PHP 8.4, Herd) + **MySQL/Postgres** 🔶 DISCUSS which (lean Postgres
  for recurring-event range queries; MySQL fine if that's what UAMS hosting offers).
- **Filament** for the admin panel (groups, events, places, moderation, users) — fast to build, decent a11y baseline we'll audit and patch.
- Public front-end: **server-rendered Blade + Alpine.js** (progressive enhancement), *not* a JS SPA. SSR is the safer WCAG 2.2 AA default and better for SEO than LiveWhale's client-rendered front-end.
- Recurrence: store the **RRULE** (RFC 5545) + exceptions; expand via php-rrule into a materialized `event_instances` table for fast feed/query reads. Mirrors LiveWhale's parent/instance model and Graph's recurrence model (§4d), and makes the importer straightforward.
- Feeds: native Laravel routes for JSON/ICS/RSS/CSV; `spatie/icalendar-generator` or similar for ICS.
- Search: database full-text to start; Meilisearch if needed later.
- Auth: Laravel local auth at launch; Entra ID OIDC fast-follow (§4e).

### Core entities
```
Group ── has many ─ Event ── has many ─ EventInstance (materialized occurrences)
  │                    ├── belongs to Place (optional)
  │                    ├── morphs Images (alt text REQUIRED unless decorative)
  │                    ├── many-to-many EventType (per dimension: type/audience/campus…)
  │                    ├── many-to-many Tag (group-local or global)
  │                    ├── has one RecurrenceRule (RRULE + exdates)
  │                    ├── has many Registrations (tier 2)
  │                    ├── has many AccessibilityCheckResults (see §6)
  │                    └── SharedEvent / Suggestion links (tier 2)
User ── many-to-many Group (with role: editor/publisher/curator/admin)
Widget (saved embed config; keeps imported LiveWhale numeric id)
LinkedCalendar (provider: ics | microsoft_graph; field mapping; sync state/delta token)
```

---

## 4. Integrations

### 4a. Feed compatibility — DECIDED (D1)
PassCal serves both:
1. **Clean internal API** (`/api/v1/...`) as the source of truth and the target for the
   Statamic addon and any new consumers.
2. **LiveWhale compatibility layer**: the `/live/{format}/events/{chainable-filters}`
   grammar with v1 JSON field names, `/live/json/v2/events`, single-event `@JSON`,
   and the widget script at `livewhale/theme/core/scripts/lwcw.js` honoring
   `data-options="id=N&format=html"`. Kept indefinitely — it's a thin router over the
   internal API and it's what keeps every existing campus embed alive.

Compatibility contract to verify during shadow mode: field names/types of v1 JSON
(including quirks: booleans as `1`/`null`, four redundant date formats, HTML-fragment
descriptions, `thumbnail:html` picture markup), RSS `livewhale:` namespace, ICS
`X-LIVEWHALE-*` props, image transform URLs (`/live/image/gid/.../width/...`).

### 4b. WordPress — verified against uams-2020 theme source
Findings from https://github.com/UAMS-Web/uams-2020:
- Integration is exactly the standard embed, in `blocks/livewhale.php:78-80`:
  `<div class="lwcw" data-options="id={N}&format=html">` + hardcoded script URL
  `https://calendar.uams.edu/livewhale/theme/core/scripts/lwcw.js`.
- Exposed to editors two ways, both rendering that template: an ACF Gutenberg block
  `acf/livewhale-calendar` (`lib/blocks.php:147-159`) and an ACF flexible-content
  module (`lib/modules.php:304-314`). Editors configure only: heading, **widget ID**,
  background color, optional geo-targeting.
- No feed parsing, no field consumption, no caching, no error handling in the theme;
  the only LiveWhale CSS touched is a heading margin fix (`assets/scss/uams-supporting/type.scss:76-82`)
  on standard `lw_events_*` classes.

**Consequences:**
1. PassCal's widget output should reuse LiveWhale's standard CSS class names
   (`lwcw`, `lw_events_day`, `lw_events_header_date`, …) so existing theme styling holds.
2. **Existing LiveWhale widget IDs must survive migration** (D2 gives us the widget
   definitions). The WP side then needs zero content edits.
3. Cutover: **hostname takeover decided (D6)** — PassCal serves `calendar.uams.edu`,
   WP needs *no change at all*. (Still worth a future theme PR making the script URL
   filterable/settings-driven for resilience.)
4. Optional later: small PassCal WP plugin (block wrapping the same embed, hostname in
   settings, graceful no-JS fallback link).

### 4c. Statamic
- **Statamic addon** providing: an `{{ passcal:events }}` Antlers tag (server-side
  fetch + render, cached — best for a11y and performance), a fieldtype for editors to
  pick groups/tags/filters or a saved widget, and optionally the same JS embed for
  parity with WP. Server-side rendering means Statamic pages don't depend on client JS
  for core content — relevant to the WCAG commitment.

### 4d. Microsoft 365 / Outlook (D5 — UAMS is a Microsoft campus)
Single **Entra ID app registration** powers both Graph sync and (later) SSO.

**Inbound — Outlook ➜ PassCal (the headline feature):**
- A PassCal group links an Outlook calendar (departmental shared mailbox or resource
  calendar) as a `LinkedCalendar` with `provider: microsoft_graph`.
- Sync via Graph `calendarView`/`events` **delta queries** (efficient incremental sync)
  plus **change-notification webhooks** for near-real-time updates; scheduled
  reconciliation as backstop. Graph's recurrence object maps cleanly onto our RRULE
  model — far richer than scraping expanded ICS.
- Field mapping per linked calendar (subject→title, body→description with HTML
  sanitization, location→Place matching, categories→tags/types, onlineMeeting→online
  fields) + per-calendar defaults (image, event type, visibility).
- **A11y interaction:** synced events pass through the same Layer-2 gates (§6).
  Events failing checks (e.g., Outlook body with bad markup, no alt text possible)
  land as **pending with a remediation queue**, not auto-published — the hard block
  (D4) applies to everything, including synced content. Sanitizer auto-fixes what it
  safely can (strip Word cruft, normalize headings) before judging.
- Permissions: application-level `Calendars.Read` scoped via Entra **application
  access policy** to only the opted-in mailboxes (avoid tenant-wide read).
  🔶 DISCUSS with UAMS IT — this needs a tenant admin.

**Outbound — PassCal ➜ Outlook:**
- Keep it subscription-based: ICS feed URLs per calendar/group/type/tag, which Outlook
  natively subscribes to, plus per-event "Add to Outlook" buttons. No Graph write
  scope needed — simpler security story. (Graph push could come later if demanded.)

### 4e. SSO (currently none — D3)
- Launch with Laravel local auth (password + 2FA for admins).
- Fast-follow: **Entra ID OIDC** via the same app registration as Graph. UAMS staff
  sign in with their Microsoft accounts; group-role assignments stay in PassCal.
  Needs the same UAMS IT/tenant-admin conversation as §4d — bundle the asks.

---

## 5. Importing from LiveWhale / UAMS (SQL/XML backups available — D2/D7)

1. **Primary source: the SQL backup.** Restore the dump locally, map LiveWhale's
   schema directly into PassCal's. This gives us everything the public API can't:
   native recurrence rules (no reverse-engineering from expanded instances), users +
   group memberships + roles, unpublished/draft events, **saved widget definitions
   (critical — the WP theme references these by numeric ID)**, RSVP/custom-field
   configs, submission-form configs, suggestion/sharing relationships, original image
   files' metadata. Phase 0 task: pull one backup, restore it, document the schema.
   (XML export kept as fallback if the SQL schema proves gnarly.)
2. **Validation oracle: the public feeds.** After import, diff PassCal's expanded
   instances, JSON field output, ICS, and RSS against calendar.uams.edu's live feeds
   for the same date ranges — this simultaneously validates the importer *and* the
   LiveWhale-compatibility layer (D1) against ground truth.
3. **Sync mode:** importer is repeatable (upsert keyed on LiveWhale ids) against fresh
   backups, so PassCal runs in shadow mode for weeks before cutover; final backup +
   import during the cutover window.
4. **A11y triage at import:** imported events bypass the *block* but get audited and
   flagged (§6); the remediation report (e.g., "188 events with images missing alt
   text") becomes a content-team work queue before/after cutover.
5. **URL preservation:** since PassCal takes over `calendar.uams.edu` (D6), match
   LiveWhale's URL scheme for event/group pages where practical and 301-redirect the
   rest; LiveWhale event ids retained as canonical ids in the compat layer.

---

## 6. WCAG 2.2 AA as a publishing gate (the differentiator)

Requirement: *no event is published unless it meets WCAG 2.2 AA.* **Hard block, no
override (D4)** — applies equally to hand-authored, imported-after-cutover, and
Graph-synced events. Three layers:

### Layer 1 — Platform conformance (our job, once)
Calendar front-end, event detail pages, widget output, admin/authoring UI conform to
WCAG 2.2 AA, including the 2.2-specific criteria: 2.4.11 Focus Not Obscured, 2.5.7
Dragging Movements (watch the date picker), 2.5.8 Target Size ≥24px, 3.2.6 Consistent
Help, 3.3.7 Redundant Entry, 3.3.8 Accessible Authentication. CI runs axe-core + pa11y
against rendered pages; manual screen-reader passes (VoiceOver, NVDA) each release;
keyboard-only test script. The widget gets special attention since it renders into
pages we don't control — we guarantee our injected markup and document host-page
requirements (the uams-2020 theme's standard `lw_*` styling makes this tractable).

### Layer 2 — Content gates at publish time (automated, blocking)
Run on every publish/update; failures **block publication** with specific, fixable messages:
| Check | Criterion |
|---|---|
| Every image has alt text, or is explicitly marked decorative | 1.1.1 |
| Description HTML: no skipped heading levels; headings start at the right level for the detail page | 1.3.1 |
| No empty links/buttons; link text meaningful (reject bare "click here"/raw long URLs) | 2.4.4 |
| Inline color/contrast in rich text meets 4.5:1 — or strip inline color entirely 🔶 DISCUSS | 1.4.3 |
| No layout-table abuse in descriptions; data tables need headers | 1.3.1 |
| Videos/embeds in description require caption attestation | 1.2.2 |
| File attachments (PDF etc.) require accessibility attestation or HTML alternative 🔶 DISCUSS strictness | 1.1.1 etc. |
| Sanitize pasted Word/Outlook/Google-Docs markup into clean semantic HTML (auto-fix, also serves Graph sync) | hygiene |
| Render the actual event detail page server-side, run axe-core headlessly, block on violations | catch-all |

The authoring form prevents most failures structurally — alt text is a required field
with a decorative checkbox; the rich-text editor has no font-color button. The best
gate is an input that can't produce the violation.

### Layer 3 — Process
- "Why was my event blocked?" messages written for non-technical event organizers, with examples.
- Graph-synced events that fail land in a per-group remediation queue with email notification to the calendar owner (they can't fix it in Outlook alt-text terms, so the queue lets them fix it in PassCal and optionally pin the fix across re-syncs).
- Accessibility statement page; per-event audit log of checks (serves UAMS's ADA Title II compliance reporting — the 2024 rule's WCAG 2.1 AA deadline makes this gate a legal asset, and 2.2 AA exceeds it).

---

## 7. Phases

**Phase 0 — Discovery (1 wk)**
Pull a LiveWhale SQL backup, restore locally, document the schema (events/recurrence,
groups, users, widgets, places, tags/types tables). Open the UAMS IT conversation:
Entra app registration (Graph read + future OIDC), hosting target, hostname-takeover
logistics (DNS/TLS for calendar.uams.edu). Pick DB. ADRs.

**Phase 1 — Core + importer (the spine)** — ✅ core complete 2026-06-12
Laravel app scaffolded; entities + migrations + models; RRULE recurrence engine
(`app/Services/Recurrence/`); importer `passcal:import-livewhale` + validator
`passcal:validate-import`. **Validation passing:** 7,850 events / 20,980 instances
round-trip exactly (977 series as RRULE incl. 35 with EXDATEs, 29 irregular as
RDATE); all aggregate counts match source; 123 widget ids preserved.
Filament 5 admin panel installed (resources for Events/Groups/Places/Tags/Types/
Widgets/Users; publish + re-check actions routed through the a11y gate); image
binaries harvested (767/768 — one 404s on the live site itself).

**Phase 2 — Public front-end + feeds + a11y gate** — ✅ complete 2026-06-12
Built: LiveWhale-compat feeds (`/live/{json|ical|rss}/events/...` with filter
grammar; v1 JSON field-for-field vs live samples incl. quirks; **JSON v2** with
meta/links envelope, pagination, response_fields groups), `/live/image/...`
serving harvested originals (transform/rev URLs accepted), `lwcw.js` at the
WP-hardcoded path + `/live/widget/render` resolving saved widget ids with `lw_*`
markup, Layer-2 publishing gate (ContentChecker/PublishGate — hard block, D4) wired
into admin, `passcal:a11y-audit` remediation report (16 of 337 upcoming events
failing: 14 alt-text, 5 tables), accessible SSR list/detail/group pages +
**month-grid view + subscribe UI** (Google/Outlook/iCal/RSS) with
LiveWhale-matching URL scheme. 22 tests passing.
*Exit criteria met:* **pa11y-ci (axe+htmlcs, WCAG2AA) passes 6/6 pages with zero
errors** (wired into GitHub Actions as a blocking job with seeded dataset);
**the unmodified uams-2020 block markup, loaded in headless Chrome against
PassCal, injects 10 events with the theme's exact CSS hook selector matching**
(`tests/embed/verify-embed.mjs`).
Deferred: search stays DB-LIKE (fine at 21k instances; Meilisearch when needed);
manual screen-reader pass scheduled before cutover (automated ≠ full Layer 1).

**Phase 3 — Integrations + auth** — ✅ code complete 2026-06-12
Built and verified:
- **Roles/permissions**: EventPolicy (editor/publisher/curator/admin, group-scoped),
  Filament panel access control, group-scoped event lists, publish gated by role.
- **Linked-calendar sync engine** (`passcal:sync-calendars`, scheduled hourly):
  provider interface, HTML sanitizer (Word/Outlook cruft auto-fix), synced events
  run through the a11y hard block — failures land as `pending` with reports (the
  remediation queue). **ICS provider verified live**: the 3 Google feeds sync
  (39 events, all gate-passing). **Graph provider** (calendarView, paged, token
  cached) + webhook receiver built and test-verified with fakes.
- **Statamic addon** (`packages/statamic-passcal`): server-rendered
  `{{ passcal:events }}` tag with feed-grammar params + caching. **Verified in a
  real Statamic install** (~/Herd/passcal-statamic-test) rendering live PassCal data.
- **Entra ID SSO scaffold**: Socialite azure driver, /auth/microsoft flow matching
  imported users by email/username, off until `PASSCAL_SSO_ENABLED` + credentials.
33 tests passing.
*Blocked on external dependencies (documented in §8):* real Outlook calendar sync
+ SSO activation need the **Entra app registration** (UAMS IT); WP verification on
the *production* theme needs a WP install with **ACF Pro** (the embed contract
itself is already browser-verified); the human **pilot editor group** is
organizational rollout, enabled by the roles work.

**Phase 4 — Parity tier 2 + cutover** — ✅ build complete 2026-06-12; cutover pending
Built and tested:
- **RSVP**: public registration form on event pages, capacity + waitlist with FIFO
  auto-promotion, confirmation email with ICS attachment, tokenized cancel link,
  Filament management (filters, CSV export, attended/no-show, cancel-with-promotion).
- **Sharing/suggestions**: suggest-to-group from the events table, target group
  accepts as linked copy (auto-synced from origin via observer, gate re-judged on
  every sync) or independent copy, or declines; email to target publishers.
- **Public submission form** (`/submit`): accessible, honeypot-guarded, creates
  pending events with submitter info + a11y report attached; emails group publishers.
- **Widget builder**: structured Filament form over the imported `args` vocabulary
  with copy-paste embed snippet.
- **Remediation queue**: failing-check details on the event edit page, red
  navigation badge counting upcoming failures.
- **`passcal:cutover-check`**: import freshness, a11y queue, widget ids, image
  harvest, endpoint health, and **live-parity sampling against calendar.uams.edu —
  currently PASSING**. (It caught and we fixed a real compat gap: ongoing multi-day
  events now stay in feeds clamped to the window start, matching LiveWhale.)
43 tests + pa11y 7/7 pages clean.
Remaining for actual cutover (operational): work any future a11y queue items, fresh
backup + final import, Entra-dependent items (Graph GA, SSO on), then
`calendar.uams.edu` + `cal.uams.edu` DNS (D6) and LiveWhale decommission window.

---

## 8. Remaining open questions

1. **Hosting:** where does PassCal run in production (on-prem UAMS, cloud)? Affects DB choice, image storage, Graph webhook reachability, and who operates the `calendar.uams.edu` cutover.
2. **DB:** Postgres vs MySQL (likely decided by hosting; LiveWhale's backup is SQL, so restoring it locally in Phase 0 will tell us its source flavor).
3. **Entra ID:** who at UAMS IT can create the app registration and application access policy? (Blocks §4d/§4e — start early, it's the longest external dependency.)
4. **A11y gate details:** strip inline text color entirely vs contrast-check it; PDF attachment policy (attestation vs require HTML alternative vs disallow).

### Resolved
- ~~Hostname~~ → takeover of calendar.uams.edu (D6)
- ~~LiveWhale data access~~ → SQL/XML backups (D7)
- ~~Payments~~ → not used (D8)
- ~~RSVP launch-criticality~~ → 6 events, zero registrations; tier 2 (D9)
