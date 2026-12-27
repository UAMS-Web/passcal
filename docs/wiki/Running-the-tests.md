The checks that run on this repository.

## The suite

The suite runs on Pest, with PHPUnit as the engine. Either entry point works:

```sh
vendor/bin/pest
php artisan test
```

## Before a push

```sh
composer test:pint
composer test:refactor
composer stan
php artisan test
```

They check formatting, the Rector rules, static analysis and the suite, and change no file. The gate is the `CI` workflow on the pull request, which calls the shared chain in `UAMS-Web/uams-ci-workflows`.

## The accessibility job

The CI workflow has an `accessibility` job. It seeds a representative dataset with `A11yCiSeeder`, serves the application and runs pa11y-ci over every covered page. The build fails on any error.

## The embed check

`node tests/embed/verify-embed.mjs` loads the markup the WordPress block emits in headless Chrome and checks that events inject from PassCal. See [Feeds and widgets](Feeds-and-widgets.md).

## Related

- [Accessibility gate](Accessibility-gate.md)
- [Local setup](Local-setup.md)
