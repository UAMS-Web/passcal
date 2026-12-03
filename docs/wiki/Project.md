Written against the `main` branch.

PassCal is a calendar system for UAMS that replaces the LiveWhale Calendar. By the end of this page you know what it covers, what it is built on and where the plan lives.

## What it provides

- Feature parity with LiveWhale.
- A LiveWhale-compatible feed and widget layer, so existing WordPress embeds keep working.
- Statamic integration.
- Microsoft Outlook sync.
- A hard WCAG 2.2 AA publishing gate.

## Stack

- Laravel on PHP 8.4, served locally by Herd.
- MySQL.
- Recurrence follows RFC 5545 RRULE (`rlanvin/php-rrule`), with a materialized `event_instances` table as the query and feed surface. This mirrors LiveWhale's occurrence model.

## Where to read more

- The plan and decision log: [`PLAN.md`](https://github.com/UAMS-Web/passcal/blob/main/PLAN.md).
- Notes on the LiveWhale database: [`docs/livewhale-schema.md`](https://github.com/UAMS-Web/passcal/blob/main/docs/livewhale-schema.md).
- Next: [Local setup](Local-setup.md).
