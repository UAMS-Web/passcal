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

## Documentation

The long-form documentation lives in the [wiki](https://github.com/UAMS-Web/passcal/wiki), published from `docs/wiki/`:

- [Importing LiveWhale data](https://github.com/UAMS-Web/passcal/wiki/Importing-LiveWhale-data): restore a backup, import it and prove the round trip
- [Artisan commands](https://github.com/UAMS-Web/passcal/wiki/Artisan-commands): every `passcal:` command
- [Integrations](https://github.com/UAMS-Web/passcal/wiki/Integrations): linked calendars, the Statamic add-on, single sign-on, roles, RSVP, sharing and public submissions
- [Feeds and widgets](https://github.com/UAMS-Web/passcal/wiki/Feeds-and-widgets): the LiveWhale-compatible feeds and the widget embed
- [Accessibility gate](https://github.com/UAMS-Web/passcal/wiki/Accessibility-gate): the WCAG 2.2 AA publishing gate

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

## License

PassCal is released under the [MIT License](LICENSE).
