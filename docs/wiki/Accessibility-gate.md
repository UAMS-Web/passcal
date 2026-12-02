Written against the `main` branch.

PassCal blocks publishing content that fails WCAG 2.2 AA. By the end of this page you know what the gate checks and where it runs.

## What the gate checks

A hard block, with no override, on:

- alt text
- heading structure
- link text
- tables
- inline color
- media captions

## Where it runs

- On every save and publish in the admin.
- On events synced from linked calendars: failures queue as `pending` with a report.
- On public submissions: the report is attached before a publisher sees the event.

## Legacy content

Imported events get `a11y_status = legacy`: audited, not blocked. New and edited events get the hard block. `php artisan passcal:a11y-audit` reports on imported content, and `--upcoming-only` limits it to upcoming events.

## Public pages

The public pages are checked with pa11y-ci (WCAG2AA, axe and HTML CodeSniffer). All pages pass with zero errors, and the check runs as a blocking CI job. See [Running the tests](Running-the-tests.md).

## Related

- [Artisan commands](Artisan-commands.md)
- [Importing LiveWhale data](Importing-LiveWhale-data.md)
