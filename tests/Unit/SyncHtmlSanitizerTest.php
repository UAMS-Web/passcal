<?php

declare(strict_types=1);

use App\Services\Sync\HtmlSanitizer;

/**
 * Sanitizer for HTML from outside sources: App\Services\Sync\HtmlSanitizer.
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
})->with(['script', 'style', 'svg', 'math', 'template', 'textarea', 'noscript']);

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
