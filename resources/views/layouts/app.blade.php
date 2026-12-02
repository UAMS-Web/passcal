<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Events') — PassCal</title>
    <style>
        :root { --ink: #1a1a1a; --accent: #9d2235; --muted: #595959; --line: #d9d9d9; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; color: var(--ink); line-height: 1.55; }
        a { color: var(--accent); }
        a:focus-visible, button:focus-visible, select:focus-visible, input:focus-visible {
            outline: 3px solid #1d4ed8; outline-offset: 2px; border-radius: 2px;
        }
        .skip-link { position: absolute; left: -9999px; top: 0; background: #fff; padding: .75rem 1.25rem; z-index: 10; }
        .skip-link:focus { left: 0; }
        header.site { background: var(--accent); color: #fff; padding: 1rem 1.5rem; }
        header.site a { color: #fff; text-decoration: none; font-size: 1.3rem; font-weight: 700; }
        main { max-width: 60rem; margin: 0 auto; padding: 1.5rem; }
        .filters { display: flex; flex-wrap: wrap; gap: 1rem; align-items: end; margin-bottom: 1.5rem; }
        .filters label { display: block; font-weight: 600; font-size: .9rem; }
        .filters select, .filters input { padding: .45rem; min-height: 2.4rem; min-width: 11rem; }
        .filters button { padding: .5rem 1.1rem; min-height: 2.75rem; min-width: 2.75rem; background: var(--accent); color: #fff; border: 0; border-radius: .25rem; cursor: pointer; }
        .day-heading { border-bottom: 2px solid var(--line); padding-bottom: .3rem; margin-top: 2rem; }
        ul.events { list-style: none; margin: 0; padding: 0; }
        ul.events li { padding: .8rem 0; border-bottom: 1px solid var(--line); display: grid; grid-template-columns: 7.5rem 1fr; gap: 1rem; }
        .time { color: var(--muted); }
        .loc { color: var(--muted); font-size: .95rem; display: block; }
        .canceled-flag { color: #b00020; font-weight: 700; }
        .event-meta { display: grid; gap: .4rem; margin: 1.25rem 0; padding: 1rem; background: #f6f6f6; border-radius: .4rem; }
        .event-meta dt { font-weight: 700; }
        .event-meta dd { margin: 0 0 .5rem; }
        footer.site { margin-top: 3rem; padding: 1.5rem; border-top: 1px solid var(--line); color: var(--muted); font-size: .9rem; }
        img { max-width: 100%; height: auto; }
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }
        .month-grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .month-grid th, .month-grid td { border: 1px solid var(--line); vertical-align: top; padding: .35rem; }
        .month-grid td { height: 6.5rem; }
        .month-grid td.other-month { background: #fafafa; color: var(--muted); }
        .day-number { font-weight: 700; }
        ul.month-events { list-style: none; margin: .25rem 0 0; padding: 0; font-size: .85rem; }
        ul.month-events li { margin-bottom: .3rem; overflow-wrap: break-word; }
        .subscribe { margin-top: 2.5rem; padding-top: 1rem; border-top: 2px solid var(--line); }
        ul.subscribe-links { list-style: none; padding: 0; display: flex; flex-wrap: wrap; gap: 1.25rem; }
        ul.subscribe-links a { display: inline-block; padding: .4rem .2rem; }
        nav.filters a { margin-right: 1rem; display: inline-block; padding: .4rem .2rem; }
        .register-form, .submit-form { max-width: 28rem; display: grid; gap: 1rem; }
        .field label { display: block; font-weight: 600; margin-bottom: .25rem; }
        .field input, .field textarea, .field select { width: 100%; padding: .5rem; min-height: 2.6rem; border: 1px solid var(--muted); border-radius: .25rem; font: inherit; }
        .field-error { color: #b00020; margin: .3rem 0 0; }
        .muted { color: var(--muted); font-weight: 400; }
        .register-form button, .submit-form button { padding: .65rem 1.3rem; min-height: 2.75rem; background: var(--accent); color: #fff; border: 0; border-radius: .25rem; cursor: pointer; font-size: 1rem; justify-self: start; }
    </style>
</head>
<body>
    <a class="skip-link" href="#main">Skip to main content</a>
    <header class="site">
        <a href="{{ route('calendar') }}">UAMS Events</a>
    </header>
    <main id="main">
        @yield('content')
    </main>
    <footer class="site">
        <p>Powered by PassCal. <a href="{{ route('submit') }}">Submit an event</a> ·
        <a href="{{ url('/live/ical/events') }}">Subscribe (iCal)</a> ·
        <a href="{{ url('/live/rss/events') }}">RSS</a></p>
    </footer>
</body>
</html>
