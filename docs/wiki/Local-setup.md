Written against the unreleased `main` branch.

By the end of this page a development copy of PassCal answers at `http://passcal.test`, runs on MySQL and has an administrator you can sign in with. The commands to install and migrate are in the [README](https://github.com/UAMS-Web/passcal/blob/main/README.md#local-setup) (Installation (README)); this page covers what those commands leave to you.

## Configure `.env`

`.env.example` already holds the values a development copy needs, so `.env` needs no edit when your MySQL server matches them:

| Key | Value in `.env.example` | Why |
| --- | --- | --- |
| `APP_URL` | `http://passcal.test` | Links and the URL `passcal:dev-user` prints are built from it. |
| `DB_CONNECTION` | `mysql` | The application and CI both run on MySQL. |
| `DB_HOST`, `DB_PORT` | `127.0.0.1`, `3306` | The `mysql` connection reads them. |
| `DB_DATABASE` | `passcal` | Create the empty database before `php artisan migrate`, for example `CREATE DATABASE passcal`. |
| `DB_USERNAME`, `DB_PASSWORD` | `root`, empty | Change them for a server that has a password. |

The file also lists the optional keys, commented out: `LIVEWHALE_DB_DATABASE`, `PASSCAL_TIMEZONE`, `PASSCAL_SSO_ENABLED` and the `PASSCAL_GRAPH_*` values. See [What is optional](#what-is-optional).

Leave `APP_ENV=local`: `passcal:dev-user` refuses to run in any other environment.

The session, cache and queue drivers are all `database`, so `php artisan migrate` creates their tables. Run it before you load a page.

## Serve it with Herd

Herd serves a folder as `<folder name>.test` when the folder is directly under one of its configured paths (by default the `Herd` folder in the home directory) or is linked. A checkout there needs nothing more. A checkout elsewhere on disk is linked from inside it:

```sh
herd link passcal
```

The link name sets the host name, so use `passcal` to get `passcal.test`. Herd serves from `public/`, so no `php artisan serve` is needed.

## Sign in

```sh
php artisan passcal:dev-user
```

The command creates (or resets) `dev@passcal.test` with administrator rights and prints the sign-in URL, `http://passcal.test/admin`. The password is `dev-passcal` unless you pass `--password`. Run it again to reset the account. See [Artisan commands](Artisan-commands.md).

The panel lets in an administrator or a member of at least one group, so any other user needs one of those.

## What is optional

Nothing below is needed to load the site, sign in or run the tests.

- **LiveWhale data.** The importer reads a restored backup over the `livewhale` connection, which reuses `DB_HOST`, `DB_USERNAME` and `DB_PASSWORD` and takes its database name from `LIVEWHALE_DB_DATABASE` (default `lwcal_uams`). See [Importing LiveWhale data](Importing-LiveWhale-data.md).
- **Single sign-on and Microsoft Graph.** Sign-in through Microsoft stays off until `PASSCAL_SSO_ENABLED=true`, and Outlook sync needs the `PASSCAL_GRAPH_*` values. See [Integrations](Integrations.md).
- **Frontend assets.** `npm install` and `npm run build` produce `public/build`. Only the Laravel `welcome` view asks for it; the calendar pages and the admin panel do not.
- **The queue and the scheduler.** `QUEUE_CONNECTION=database` queues work in the `jobs` table, and `passcal:sync-calendars` is scheduled hourly. Neither runs by itself locally: use `php artisan queue:listen` and `php artisan schedule:work` while testing either, or run `php artisan passcal:sync-calendars` once by hand.

## Troubleshooting

### `passcal.test` does not load

The folder is not linked, or the link has another name. Run `herd link passcal` from the checkout, then check that `herd links` lists it.

### `No application encryption key has been specified`

`.env` has an empty `APP_KEY`. Run `php artisan key:generate`.

### `SQLSTATE[HY000] [1049] Unknown database 'passcal'`

The database in `DB_DATABASE` does not exist. Create it, then run `php artisan migrate` again.

### `Refusing: not a local environment.`

`passcal:dev-user` found `APP_ENV` set to something other than `local`. Set `APP_ENV=local` in `.env`.

### `'vite' is not recognized as an internal or external command`

`npm run build` ran before `npm install`, so `node_modules` has no `vite`. Run `npm install`, then `npm run build`.

### `Unable to locate file in Vite manifest`

A page asked for the built assets and `public/build` does not exist. Run `npm install` and `npm run build`.

## Next

- Load existing calendar data: [Importing LiveWhale data](Importing-LiveWhale-data.md).
- Run the checks: [Running the tests](Running-the-tests.md).
