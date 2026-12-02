/* PassCal lwcw-compatible widget loader.
 * Drop-in replacement for LiveWhale's lwcw.js: scans .lwcw elements, reads
 * data-options ("id=540&format=html"), fetches rendered HTML, injects it.
 */
(function () {
    'use strict';
    var ENDPOINT = @json($endpoint);

    function load(el) {
        if (el.getAttribute('data-lwcw-loaded')) return;
        el.setAttribute('data-lwcw-loaded', '1');
        var options = el.getAttribute('data-options') || '';
        fetch(ENDPOINT + '?' + options, { mode: 'cors' })
            .then(function (r) { return r.ok ? r.text() : ''; })
            .then(function (html) { if (html) el.innerHTML = html; })
            .catch(function () { /* leave the container empty, like LiveWhale */ });
    }

    function init() {
        var els = document.querySelectorAll('.lwcw');
        for (var i = 0; i < els.length; i++) load(els[i]);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
