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

The commands run unchanged in cmd, PowerShell 5.1 and bash.

1. Install the PHP dependencies:

   ```sh
   composer install
   ```

2. Create the environment file, which keeps an existing one, and the application key:

   ```sh
   php -r "file_exists('.env') || copy('.env.example', '.env');"
   php artisan key:generate
   ```

3. Create an empty MySQL database named `passcal`. `.env.example` points at it on `127.0.0.1:3306` as `root` with no password, so `.env` needs an edit only when your server differs. The wiki's [Local setup](https://github.com/UAMS-Web/passcal/wiki/Local-setup#configure-env) page lists the values.

4. Create the tables:

   ```sh
   php artisan migrate
   ```

5. Create a local administrator:

   ```sh
   php artisan passcal:dev-user
   ```

6. Link the checkout in Herd, only when it is outside a folder Herd already serves. Herd serves any folder directly inside its configured paths (by default the `Herd` folder in your home directory) as `<folder name>.test`, so a checkout there needs no link. Anywhere else, run this from the checkout:

   ```sh
   herd link passcal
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
- [Running the tests](https://github.com/UAMS-Web/passcal/wiki/Running-the-tests): the suite, the checks to run before a push, and the accessibility and embed checks

## Tests

`vendor/bin/pest` or `php artisan test`. The [Running the tests](https://github.com/UAMS-Web/passcal/wiki/Running-the-tests) page covers the checks to run before a push and the other checks in `CI`. The gate is the `CI` workflow on the pull request, which calls the shared chain in `UAMS-Web/uams-ci-workflows`.

## License

PassCal is released under the [MIT License](LICENSE).
