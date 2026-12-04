<?php

declare(strict_types=1);

use App\Services\Sync\HtmlSanitizer;

/**
 * Sanitizer for HTML from outside sources: App\Services\Sync\HtmlSanitizer.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - Removing `meta` or `link` from REMOVE: void elements, where unwrapping
 *   gives the same output.
 * - Dropping `strtolower()`: the parser already lowercases names.
 * - The scheme check's PCRE fallback: no input can reach it.
 */
function cleanSyncedHtml(string $html): ?string
{
    return (new HtmlSanitizer)->sanitize($html);
}

it('drops a link or source with an unsafe scheme', function (string $url): void {
    expect(cleanSyncedHtml("<p><a href=\"{$url}\">t</a><img src=\"{$url}\" alt=\"a\"></p>"))
        ->toBe('<p><a>t</a><img alt="a"></p>');
})->with([
    'javascript' => 'javascript:alert(1)',
    'mixed case with a leading space' => ' JaVaScRiPt:alert(1)',
    'a tab inside the scheme' => 'java&#9;script:alert(1)',
    'a newline inside the scheme' => 'java&#10;script:alert(1)',
    'data' => 'data:text/html,x',
    'vbscript' => 'vbscript:x',
]);

it('keeps safe link targets', function (string $url): void {
    expect(cleanSyncedHtml("<p><a href=\"{$url}\">t</a></p>"))->toBe("<p><a href=\"{$url}\">t</a></p>");
})->with(['https://uams.edu/a', 'HTTP://uams.edu', 'mailto:a@uams.edu', 'tel:+15015550100', '/events/1', 'page.html', '#top']);

it('allows only web schemes in a source', function (): void {
    expect(cleanSyncedHtml('<img src="mailto:a@uams.edu" alt="a">'))->toBe('<img alt="a">')
        ->and(cleanSyncedHtml('<img src="https://uams.edu/i.png" alt="a">'))->toBe('<img src="https://uams.edu/i.png" alt="a">');
});

it('removes active content with everything in it', function (string $tag): void {
    expect(cleanSyncedHtml("<p>a</p><div><{$tag}>gone</{$tag}></div>"))->toBe('<p>a</p><div></div>');
})->with(['script', 'style', 'title', 'xml', 'applet', 'svg', 'math', 'template', 'textarea', 'noscript']);

it('never turns raw text into markup', function (string $tag): void {
    expect((string) cleanSyncedHtml("<p>a</p><{$tag}><img src=x onerror=alert(1)></{$tag}>"))
        ->not->toContain('onerror');
})->with(['xmp', 'noembed', 'noframes', 'plaintext', 'iframe', 'embed']);

it('unwraps unknown tags and cleans what was inside', function (): void {
    expect(cleanSyncedHtml('<form action="https://evil.test"><font><a href="javascript:x" onclick="y()">t</a></font><button>b</button></form>'))
        ->toBe('<a>t</a>b');
});

it('keeps frames and video for the gate to judge, without scripts or namespaces', function (): void {
    expect(cleanSyncedHtml('<p xmlns="u">a</p><iframe src="javascript:alert(1)" srcdoc="x"></iframe><video src="https://uams.edu/v.mp4"></video>'))
        ->toBe('<p>a</p><iframe></iframe><video src="https://uams.edu/v.mp4"></video>');
});

it('removes comments', function (): void {
    expect(cleanSyncedHtml('<p>a<!-- <img src=x onerror=alert(1)> -->b</p>'))->toBe('<p>ab</p>');
});

// libxml builds differ in what they keep of a leading control character.
it('never keeps a scheme hidden behind a control character', function (): void {
    expect((string) cleanSyncedHtml('<p><a href="&#1;javascript:alert(1)">t</a></p>'))->not->toContain('alert');
});

it('keeps the text that follows a link written in angle brackets', function (string $url): void {
    expect((string) cleanSyncedHtml("<p>Register at <{$url}> by Friday.</p><p>Lunch provided.</p>"))
        ->toContain('by Friday.', 'Lunch provided.');
})->with(['https://uams.edu/register', 'tel:+15015550100', 'http://maps.example/x']);

it('keeps harmless formatting whose loss would change the meaning', function (): void {
    $html = '<p>Price <del>$10</del> <ins>$5</ins></p><dl><dt>Time</dt><dd>9am</dd></dl>';

    expect(cleanSyncedHtml($html))->toBe($html);
});

it('keeps the text after an unclosed element that is not allowed', function (string $tag): void {
    expect((string) cleanSyncedHtml("<p>Use the <{$tag}> menu. See you there.</p>"))->toContain('See you there.');
})->with(['select', 'embed', 'object']);

it('keeps every allowed element', function (string $tag): void {
    expect((string) cleanSyncedHtml("<div><{$tag}>x</{$tag}></div><i>y</i>"))->toMatch("#<{$tag}[ />]#");
})->with([
    'p', 'br', 'hr', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'sup', 'sub', 'pre', 'code',
    'a', 'ul', 'ol', 'li', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'img', 'figure', 'figcaption',
    'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'iframe', 'video', 'audio',
    'source', 'track', 'del', 'ins', 'mark', 'small', 'abbr', 'cite', 'q', 'address', 'dl', 'dt', 'dd',
    'section', 'article', 'header', 'footer',
]);

it('keeps every allowed attribute', function (): void {
    $html = '<p><a href="/x" title="t">a</a><img src="/i.png" alt="b"></p>'
        .'<table><tr><td colspan="2" rowspan="3" scope="row">c</td></tr></table>';

    expect(str_replace("\n", '', (string) cleanSyncedHtml($html)))->toBe($html);
});

it('keeps the other link schemes and a plain web source', function (): void {
    $html = '<p><a href="sms:+15015550100">s</a><a href="geo:34.7,-92.3">g</a>'
        .'<a href="webcal://uams.edu/c.ics">w</a><img src="http://uams.edu/i.png" alt="i"></p>';

    expect(cleanSyncedHtml($html))->toBe($html);
});

it('keeps a colon in an attribute that is not a URL', function (): void {
    $html = '<p><img src="/i.png" alt="Note: bring ID" title="Room: 5"></p>';

    expect(cleanSyncedHtml($html))->toBe($html);
});

it('goes on cleaning after a removed element', function (): void {
    expect(cleanSyncedHtml('<script>a</script><a href="javascript:x">t</a>'))->toBe('<a>t</a>');
});

it('returns blank input as it came', function (?string $html): void {
    expect((new HtmlSanitizer)->sanitize($html))->toBe($html);
})->with(['null' => [null], 'empty' => [''], 'spaces' => ['   ']]);

it('turns plain text into a trimmed paragraph with line breaks', function (): void {
    expect(cleanSyncedHtml("  a & b\nc  "))->toBe("<p>a &amp; b<br />\nc</p>");
});

// Some libxml builds read a prefixed name as the bare one.
it('keeps the text of a pseudo-namespaced Office tag', function (): void {
    expect(cleanSyncedHtml('<p>a<v:style>kept</v:style></p>'))->toBe('<p>akept</p>');
});

it('reads the input as UTF-8', function (): void {
    expect(cleanSyncedHtml('<p>café ñ</p>'))->toBe('<p>café ñ</p>');
});

it('raises no parser warnings for markup libxml does not know', function (): void {
    $warnings = [];
    set_error_handler(function (int $level, string $message) use (&$warnings): bool {
        $warnings[] = $message;

        return true;
    });

    try {
        cleanSyncedHtml('<p></div><nope>x</nope></p>');
    } finally {
        restore_error_handler();
    }

    expect($warnings)->toBe([]);
});

it('trims the result and answers null when nothing is left', function (): void {
    expect(cleanSyncedHtml('<font> x </font>'))->toBe('x')
        ->and(cleanSyncedHtml('<script>x</script>'))->toBeNull();
});

// Without the closing body tag, newer libxml reads this unterminated tag as text.
it('drops an unterminated closing tag at the end', function (): void {
    expect(cleanSyncedHtml('<b>t</b></'))->toBe('<b>t</b>');
});

// The prefixed-tag strip runs over the raw string, before the parser sees it.
it('strips a pseudo-namespaced tag even from inside an attribute', function (): void {
    expect(cleanSyncedHtml('<p title="<o:p>">a</p>'))->toBe('<p title="">a</p>');
});

// The older libxml needs the closing body tag for this one.
it('drops an unterminated processing instruction at the end', function (): void {
    expect(cleanSyncedHtml('t<?x'))->toBe('t');
});
