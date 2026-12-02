Written against the `main` branch.

By the end of this page a restored LiveWhale backup has been imported and the import has been checked event by event.

## Steps

1. Unpack the backup: `tar -xzf livewhale_data.sql.tar.gz --strip-components=6`.
2. Create a database for it and load the dump into that database with `mysql`. The importer reads it over the `livewhale` database connection; the database name is set by `LIVEWHALE_DB_DATABASE`.
3. Import everything: `php artisan passcal:import-livewhale --fresh`.
4. Prove the round trip: `php artisan passcal:validate-import`.

The importer is idempotent. It upserts on LiveWhale ids, so it can run again against a fresher backup.

## How the importer behaves

- **Recurring events.** LiveWhale stores one row per occurrence. Rows of one series share an `eid` hash, and the rule fields are repeated on every row. The importer rebuilds one RRULE per series and checks that its expansion reproduces the source rows exactly. A series with editor-deleted occurrences becomes an RRULE plus EXDATEs. A series that fits no clean rule falls back to an explicit RDATE list. Instances are always written verbatim from the source rows, so the data never depends on the rule being right, and `passcal:validate-import` proves the round trip for every event.
- **Widgets keep their LiveWhale ids.** The WordPress theme references saved widgets by numeric id, so the ids must survive. See [Feeds and widgets](Feeds-and-widgets.md).
- **Time zones.** Datetimes in the dump are UTC. Recurrence math runs in each event's local time zone, so wall-clock times hold across daylight saving changes. Storage is UTC.
- **Accessibility status.** Imported events get `a11y_status = legacy`: audited, not blocked. New and edited events get the hard block. See [Accessibility gate](Accessibility-gate.md).
- **Users.** Passwords do not migrate. Imported users get random hashes and reset at onboarding; Entra ID single sign-on is planned.

## Images

The originals are not in the SQL dump. `php artisan passcal:harvest-images` downloads them from the live site. See [Artisan commands](Artisan-commands.md).

## Reference

Notes on the dump's tables and patterns: [`docs/livewhale-schema.md`](https://github.com/UAMS-Web/passcal/blob/main/docs/livewhale-schema.md).
