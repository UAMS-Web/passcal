<?php

declare(strict_types=1);

use App\Models\Event;
use App\Services\Accessibility\ContentChecker;

/**
 * The content checks: App\Services\Accessibility\ContentChecker.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - The two string casts: the columns are strings.
 * - The heading level's integer cast: a digit string behaves the same.
 *
 * @param  array<string, mixed>  $attrs
 * @return string[] the checks that failed, in order
 */
function contentFailures(array $attrs): array
{
    $event = new Event($attrs);
    $event->setRelation('images', collect());

    return array_column((new ContentChecker)->check($event)->failures, 'check');
}

/** @return string[] */
function descriptionFailures(string $html): array
{
    return contentFailures(['description' => $html]);
}

it('checks the online instructions as well as the description', function (): void {
    expect(contentFailures(['online_instructions' => '<iframe></iframe>']))->toBe(['media_captions']);
});

it('wants a full address for an online event', function (): void {
    expect(contentFailures(['online_url' => 'zoom.us/j/1']))->toBe(['online_url'])
        ->and(contentFailures(['online_url' => 'https://zoom.us/j/1']))->toBe([]);
});

it('reserves heading levels one and two', function (string $html, array $failures): void {
    expect(descriptionFailures($html))->toBe($failures);
})->with([
    'a level three heading' => ['<h3>a</h3>', []],
    'a level two heading' => ['<h2>a</h2>', ['heading_level']],
    'a level two among lower ones' => ['<h2>a</h2><h3>b</h3>', ['heading_level']],
]);

it('reports the first skipped heading level once', function (string $html, array $failures): void {
    expect(descriptionFailures($html))->toBe($failures);
})->with([
    'one step down' => ['<h3>a</h3><h4>b</h4>', []],
    'back up' => ['<h4>a</h4><h3>b</h3>', []],
    'a skip' => ['<h3>a</h3><h5>b</h5><h6>c</h6>', ['heading_skip']],
]);

it('rejects link text that says nothing', function (string $text): void {
    expect(descriptionFailures("<a href=\"/x\"> {$text} </a>"))->toBe(['link_text']);
})->with(['click here', 'here', 'Read More', 'more', 'link', 'this link', 'learn more']);

it('wants a link to have text or a described image', function (string $inner, array $failures): void {
    expect(descriptionFailures("<a href=\"/x\">{$inner}</a>"))->toBe($failures);
})->with([
    'nothing' => ['', ['empty_link']],
    'an image with blank alt' => ['<img src="/i" alt="  ">', ['empty_link']],
    'a described image' => ['<img src="/i" alt="Map">', []],
    'a described image beside a decorative one' => ['<img src="/i" alt="Map"><img src="/j" alt="">', []],
]);

it('rejects only a long address used as link text', function (): void {
    $long = 'https://uams.edu/'.str_repeat('a', 40);

    expect(descriptionFailures("<a href=\"/x\">{$long}</a>"))->toBe(['link_url_text'])
        ->and(descriptionFailures('<a href="/x">https://uams.edu/a</a>'))->toBe([]);
});

// Read as UTF-8 the accented letter is two bytes, which keeps this address under the limit.
it('reads the content as UTF-8', function (): void {
    expect(descriptionFailures('<a href="/x">https://'.str_repeat('a', 36).'é</a>'))->toBe([]);
});

it('wants alt on inline images, headers on tables and no text color', function (string $html, array $failures): void {
    expect(descriptionFailures($html))->toBe($failures);
})->with([
    'an image without alt' => ['<img src="/i">', ['inline_image_alt']],
    'a decorative image' => ['<img src="/i" alt="">', []],
    'a table without headers' => ['<table><tr><td>a</td></tr></table>', ['table_headers']],
    'a table with headers' => ['<table><tr><th>a</th></tr></table>', []],
    'two colored runs' => ['<p style="color: red">a</p><p style="color: blue">b</p>', ['inline_color']],
    'a background color' => ['<p style="background-color: red">a</p>', []],
    'two embeds' => ['<iframe></iframe><video></video>', ['media_captions']],
]);

it('raises no parser warnings for markup libxml does not know', function (): void {
    $warnings = [];
    set_error_handler(function (int $level, string $message) use (&$warnings): bool {
        $warnings[] = $message;

        return true;
    });

    try {
        descriptionFailures('<p></div><nope>x</nope></p>');
    } finally {
        restore_error_handler();
    }

    expect($warnings)->toBe([]);
});

// Which unterminated ending depends on the closing body tag differs between libxml builds.
it('judges link text the same when the content ends mid-tag', function (string $ending): void {
    expect(descriptionFailures("<a href=\"/x\">more{$ending}"))->toBe(['link_text']);
})->with(['a processing instruction' => '<?x', 'a closing tag' => '</']);
