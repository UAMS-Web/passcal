Written against the `main` branch.

By the end of this page a development copy of PassCal has its dependencies installed, an application key and a migrated database.

## Steps

1. Install the PHP dependencies: `composer install`.
2. Create the environment file and key: `cp .env.example .env && php artisan key:generate`. Then set the `DB_*` values in `.env`.
3. Create the database: `mysql -u root -e "CREATE DATABASE passcal"`.
4. Run the migrations: `php artisan migrate`.

The application is a Laravel project on PHP 8.4. Herd serves it locally.

## Next

- Load existing calendar data: [Importing LiveWhale data](Importing-LiveWhale-data.md).
- Create a local administrator with `php artisan passcal:dev-user`, described in [Artisan commands](Artisan-commands.md).
- Run the checks: [Running the tests](Running-the-tests.md).
