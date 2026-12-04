<?php

declare(strict_types=1);

use App\Services\Accessibility\AuthorHtmlSanitizer;

/**
 * Sanitizer for author-entered HTML: App\Services\Accessibility\AuthorHtmlSanitizer.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - Removing `embed`, `input`, `img`, `meta` or `link` from REMOVE: void
 *   elements, where unwrapping gives the same output.
 * - Dropping `strtolower()`: the parser already lowercases names.
 */
function cleanAuthorHtml(?string $html): ?string
{
    return (new AuthorHtmlSanitizer)->sanitize($html);
}

it('cleans Word paste junk', function (): void {
    $word = '<p class="MsoNormal" style="margin:0in;font-family:Calibri">'
        .'<span style="color:#FF0000;font-size:14pt">Important</span> meeting<o:p></o:p></p>'
        .'<!--[if gte mso 9]><xml>cruft</xml><![endif]-->';

    expect(cleanAuthorHtml($word))->toBe('<p>Important meeting</p>');
});

it('normalizes b and i and demotes headings to h3', function (): void {
    expect(cleanAuthorHtml('<h1>Big Title</h1><p><b>bold</b> and <i>italic</i></p>'))
        ->toBe('<h3>Big Title</h3><p><strong>bold</strong> and <em>italic</em></p>');
});

it('removes disallowed embeds and scripts entirely', function (): void {
    expect(cleanAuthorHtml('<p>Safe text</p><script>alert(1)</script><iframe src="https://x.test"></iframe><img src="x.jpg">'))
        ->toBe('<p>Safe text</p>');
});

it('unwraps tables but keeps their text', function (): void {
    expect(cleanAuthorHtml('<table><tr><td>Cell one</td><td>Cell two</td></tr></table>'))
        ->not->toContain('<table')
        ->toContain('Cell one', 'Cell two');
});

it('keeps safe hrefs on links and drops every other attribute', function (): void {
    expect(cleanAuthorHtml('<p><a href="https://uams.edu/x" target="_blank" onclick="x()" style="color:red">good</a> <a href="mailto:a@b.test">mail</a></p>'))
        ->toBe('<p><a href="https://uams.edu/x">good</a> <a href="mailto:a@b.test">mail</a></p>');
});

it('unwraps a link with a javascript href', function (): void {
    expect(cleanAuthorHtml('<p><a href="javascript:alert(1)">click me</a></p>'))->toBe('<p>click me</p>');
});

it('keeps lists and blockquotes', function (): void {
    $html = '<ul><li>One</li><li>Two</li></ul><blockquote><p>Quoted</p></blockquote>';

    expect(cleanAuthorHtml($html))->toBe($html);
});

it('unwraps divs and spans and font tags', function (): void {
    expect(cleanAuthorHtml('<div><p><span class="x"><font color="red">Hello</font></span> world</p></div>'))
        ->toBe('<p>Hello world</p>');
});

it('returns null for blank input', function (?string $html): void {
    expect(cleanAuthorHtml($html))->toBeNull();
})->with([
    'null' => [null],
    'whitespace only' => ['  '],
    'an empty div' => ['<div></div>'],
]);

it('removes a disallowed element together with its content', function (string $tag): void {
    expect(cleanAuthorHtml("<p>a</p><div><{$tag}>gone</{$tag}></div><p>b</p>"))->toBe('<p>a</p><p>b</p>');
})->with(['script', 'style', 'iframe', 'video', 'audio', 'object', 'form', 'button', 'title', 'xml']);

// Whether libxml gives `embed` children differs between builds, so only the tag is asserted.
it('removes an embed tag', function (): void {
    expect(cleanAuthorHtml('<p>a</p><div><embed src="https://uams.edu/x"></div>'))->toBe('<p>a</p>');
});

it('keeps ordered lists and line breaks', function (): void {
    $html = '<ol><li>x<br>y</li></ol>';

    expect(cleanAuthorHtml($html))->toBe($html);
});

it('demotes every other heading level to h3', function (string $tag): void {
    expect(cleanAuthorHtml("<{$tag}>Title</{$tag}>"))->toBe('<h3>Title</h3>');
})->with(['h2', 'h4', 'h5', 'h6']);

it('keeps the text of a pseudo-namespaced Office tag', function (): void {
    expect(cleanAuthorHtml('<p>a<v:shape>kept</v:shape></p>'))->toBe('<p>akept</p>');
});

it('reads the input as UTF-8', function (): void {
    expect(cleanAuthorHtml('<p>café ñ</p>'))->toBe('<p>café ñ</p>');
});

it('raises no parser warnings for markup libxml does not know', function (): void {
    $warnings = [];
    set_error_handler(function (int $level, string $message) use (&$warnings): bool {
        $warnings[] = $message;

        return true;
    });

    try {
        cleanAuthorHtml('<p></div><nope>x</nope></p>');
    } finally {
        restore_error_handler();
    }

    expect($warnings)->toBe([]);
});

it('trims the whitespace left around the result', function (): void {
    expect(cleanAuthorHtml('<div> x </div>'))->toBe('x');
});

// libxml builds differ in where they create a processing-instruction node.
it('removes processing instructions', function (string $input, string $expected): void {
    expect(cleanAuthorHtml($input))->toBe($expected);
})->with([
    'inside text' => ['<p>a<?php echo 1 ?>b</p>', '<p>ab</p>'],
    'first in a paragraph' => ['<p><?x y?>b</p>', '<p>b</p>'],
    'between blocks' => ['<p>a</p><?x y?><p>b</p>', '<p>a</p><p>b</p>'],
    'inside a list' => ['<ul><?x y?><li>a</li></ul>', '<ul><li>a</li></ul>'],
]);

it('drops an href on anything but a link, and other attributes on a link', function (): void {
    expect(cleanAuthorHtml('<p href="https://uams.edu">t</p>'))->toBe('<p>t</p>')
        ->and(cleanAuthorHtml('<p><a href="https://uams.edu" title="https://uams.edu">t</a></p>'))
        ->toBe('<p><a href="https://uams.edu">t</a></p>');
});

it('accepts an href with surrounding whitespace', function (): void {
    expect(cleanAuthorHtml('<p><a href="  https://uams.edu/y">t</a></p>'))
        ->toContain('<a href=', 'https://uams.edu/y');
});

it('carries no attribute over to a renamed element', function (string $input): void {
    expect(cleanAuthorHtml($input))->toBe('<strong>a</strong>');
})->with([
    'an xml attribute' => ['<b xml:lang="en">a</b>'],
    'a namespace declaration' => ['<b xmlns="u">a</b>'],
    'a name the DOM refuses' => ['<b .x="1">a</b>'],
]);

// Without the closing body tag the parser reads this unterminated tag differently.
it('drops an unterminated processing instruction at the end', function (): void {
    expect(cleanAuthorHtml('t<?x'))->toBe('t');
});

it('removes namespace declarations from allowed elements', function (string $input, string $expected): void {
    expect(cleanAuthorHtml($input))->toBe($expected);
})->with([
    'a default namespace' => ['<p><em xmlns="u">a</em></p>', '<p><em>a</em></p>'],
    'a prefixed namespace' => ['<p xmlns:x="u">a</p>', '<p>a</p>'],
    'beside a kept href' => ['<p><a xmlns="u" href="https://uams.edu">t</a></p>', '<p><a href="https://uams.edu">t</a></p>'],
]);

it('never turns raw text into markup', function (string $tag): void {
    expect((string) cleanAuthorHtml("<p>a</p><{$tag}><img src=x onerror=alert(1)></{$tag}>"))
        ->not->toContain('<img', 'onerror');
})->with(['xmp', 'noembed', 'noframes', 'plaintext']);

// Which unterminated input depends on the closing body tag differs by libxml version.
it('drops an unterminated closing tag at the end', function (): void {
    expect(cleanAuthorHtml('<p>t</p></'))->toBe('<p>t</p>');
});
