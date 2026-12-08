Written against the unreleased `main` branch.

The integrations PassCal ships, one section each.

## Linked calendars

- **ICS feeds** are live. The three Google calendars imported from LiveWhale sync hourly.
- **Microsoft Graph and Outlook** are code-ready and activate when the `PASSCAL_GRAPH_*` environment variables are set. `config/passcal.php` lists the Entra app-registration steps.
- Synced events pass through the same WCAG hard block. A failure queues the event as `pending` with a report instead of publishing it.

## Statamic

The Statamic add-on, [`UAMS-Web/aether-passcal`](https://github.com/UAMS-Web/aether-passcal), provides the `{{ passcal:events }}` tag. Install it with Composer:

```bash
composer require uams-web/aether-passcal:^0.1
```

Set `PASSCAL_BASE_URL` to the PassCal site; it defaults to `https://calendar.uams.edu`. The add-on's README covers the tag and its settings.

## Entra ID single sign-on

The route is `/auth/microsoft` (Socialite). It stays off until `PASSCAL_SSO_ENABLED=true` and the shared Graph credentials are set. It matches imported users by email or username.

## Roles

Editor, publisher, curator and admin, scoped to a group and imported from LiveWhale. Publishing requires publisher or above and always passes the accessibility gate. See [Accessibility gate](Accessibility-gate.md).

## RSVP

Capacity, a waitlist with first-in, first-out promotion, a confirmation email with an ICS attachment and cancel links. Registrations are managed in the admin, with CSV export.

## Sharing

Suggest an event to another group. The receiving group accepts it as a linked copy (kept in sync automatically) or as an independent copy.

## Public submissions

`/submit` sends moderated pending events to group publishers, with the accessibility report already attached.

## Admin

A Filament panel at `/admin` covers events, groups, places, tags, types, widgets and users. Its publish and re-check actions go through the gate.
