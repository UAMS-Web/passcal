Written against the `main` branch.

By the end of this page you know which LiveWhale-style URLs PassCal serves and how the WordPress widget embed keeps working.

## Feeds

PassCal serves the LiveWhale feed shapes under the same paths:

- `/live/json/events/...`
- `/live/json/v2/events/...`, with a meta and links envelope, pagination and `response_fields` groups
- `/live/ical/events/...`
- `/live/rss/events/...`

The filters chain in the path, as in LiveWhale: group, tag, category, audience, start_date, end_date, only_starred, search, max and others. Both JSON shapes mirror the existing calendar's output field for field.

## Widget embed

The snippet the UAMS WordPress theme emits works against PassCal:

- `lwcw.js` is served at the path the theme hardcodes.
- Saved widget ids are resolved from the import, so the numeric ids the theme references still work.
- The markup uses the `lw_*` classes the theme already styles.

`node tests/embed/verify-embed.mjs` loads the exact markup the theme's WordPress block emits in headless Chrome and proves that events inject from PassCal and that the theme's CSS selectors match.

## Images

Harvested originals are served at LiveWhale-style `/live/image/...` URLs.

## Event links

The public URL scheme matches LiveWhale's, so old event links survive a change of hostname.

## Related

- [Importing LiveWhale data](Importing-LiveWhale-data.md)
- [Integrations](Integrations.md)
