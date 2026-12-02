@php
    $feedPath = '/live/ical/events' . ($group ? '/group/' . rawurlencode($group->name) : '');
    $webcal = preg_replace('#^https?#', 'webcal', url($feedPath));
    $rss = url('/live/rss/events' . ($group ? '/group/' . rawurlencode($group->name) : ''));
    $label = $group ? ($group->public_name ?: $group->name) . ' events' : 'all events';
@endphp
<section class="subscribe" aria-labelledby="subscribe-heading">
    <h2 id="subscribe-heading">Subscribe to {{ $label }}</h2>
    <ul class="subscribe-links">
        <li><a href="https://calendar.google.com/calendar/r?cid={{ urlencode($webcal) }}">Google Calendar</a></li>
        <li><a href="https://outlook.office.com/calendar/0/addfromweb?url={{ urlencode($webcal) }}&name={{ urlencode($label) }}">Outlook</a></li>
        <li><a href="{{ $webcal }}">iCal / Apple Calendar</a></li>
        <li><a href="{{ $rss }}">RSS</a></li>
    </ul>
</section>
