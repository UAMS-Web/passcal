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

Requirements: PHP 8.4, Composer, Node.js with npm, a MySQL server, and [Herd](https://herd.laravel.com) to serve the site at `http://passcal.test`.

```sh
composer install
cp .env.example .env && php artisan key:generate
# set APP_URL and the DB_* values in .env, then create the database
php artisan migrate
php artisan passcal:dev-user
herd link passcal   # skip when the checkout is inside your Herd folder
```

Then open `http://passcal.test/admin` and sign in with the address and password `passcal:dev-user` prints. The [Local setup](https://github.com/UAMS-Web/passcal/wiki/Local-setup) wiki page has the `.env` values, the optional services, the queue and troubleshooting.

## Documentation

The long-form documentation lives in the [wiki](https://github.com/UAMS-Web/passcal/wiki), published from `docs/wiki/`:

- [Project](https://github.com/UAMS-Web/passcal/wiki/Project): what PassCal covers and where the plan lives
- [Local setup](https://github.com/UAMS-Web/passcal/wiki/Local-setup): configure, serve and sign in to a development copy
- [Importing LiveWhale data](https://github.com/UAMS-Web/passcal/wiki/Importing-LiveWhale-data): restore a backup, import it and prove the round trip
- [Feeds and widgets](https://github.com/UAMS-Web/passcal/wiki/Feeds-and-widgets): the LiveWhale-compatible feeds and the widget embed
- [Integrations](https://github.com/UAMS-Web/passcal/wiki/Integrations): linked calendars, the Statamic add-on, single sign-on, roles, RSVP, sharing and public submissions
- [Artisan commands](https://github.com/UAMS-Web/passcal/wiki/Artisan-commands): every `passcal:` command
- [Accessibility gate](https://github.com/UAMS-Web/passcal/wiki/Accessibility-gate): the WCAG 2.2 AA publishing gate
- [Running the tests](https://github.com/UAMS-Web/passcal/wiki/Running-the-tests): the suite, local CI and the accessibility and embed checks

## Tests

`vendor/bin/pest` or `php artisan test`. The [Running the tests](https://github.com/UAMS-Web/passcal/wiki/Running-the-tests) page covers local CI and the other checks. The gate is the `CI` workflow on the pull request, which calls the shared chain in `UAMS-Web/uams-ci-workflows`.

## License

PassCal is released under the [MIT License](LICENSE).
