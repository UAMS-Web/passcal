<?php

declare(strict_types=1);

use App\Services\Accessibility\AuthorHtmlSanitizer;

/**
 * Sanitizer for author-entered HTML: App\Services\Accessibility\AuthorHtmlSanitizer.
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
