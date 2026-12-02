Written against the `main` branch.

Every `passcal:` command in `app/Console/Commands/`, with what it does. Run each with `php artisan <command>`.

| Command | What it does |
| --- | --- |
| `passcal:import-livewhale` | Imports a restored LiveWhale backup. `--fresh` runs a full import. Idempotent. |
| `passcal:validate-import` | Proves the import round trip for every event. |
| `passcal:harvest-images` | Downloads image originals from the live site, since the SQL dump holds none. |
| `passcal:a11y-audit` | Runs the WCAG content audit and prints a remediation report. `--upcoming-only` limits it to upcoming events. |
| `passcal:sync-calendars` | Syncs linked ICS and Outlook calendars. Also scheduled hourly. |
| `passcal:cutover-check` | Checks cutover readiness, including live-parity sampling. |
| `passcal:dev-user` | Creates a local development administrator. Local development only. |

## Related

- [Importing LiveWhale data](Importing-LiveWhale-data.md)
- [Accessibility gate](Accessibility-gate.md)
- [Integrations](Integrations.md)
