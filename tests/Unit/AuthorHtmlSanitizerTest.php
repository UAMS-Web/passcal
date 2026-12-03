<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Accessibility\AuthorHtmlSanitizer;
use PHPUnit\Framework\TestCase;

class AuthorHtmlSanitizerTest extends TestCase
{
    private function clean(?string $html): ?string
    {
        return (new AuthorHtmlSanitizer)->sanitize($html);
    }

    public function test_word_paste_junk_comes_out_clean(): void
    {
        $word = '<p class="MsoNormal" style="margin:0in;font-family:Calibri">'
            .'<span style="color:#FF0000;font-size:14pt">Important</span> meeting<o:p></o:p></p>'
            .'<!--[if gte mso 9]><xml>cruft</xml><![endif]-->';

        $this->assertSame('<p>Important meeting</p>', $this->clean($word));
    }

    public function test_b_i_normalize_and_headings_demote_to_h3(): void
    {
        $this->assertSame(
            '<h3>Big Title</h3><p><strong>bold</strong> and <em>italic</em></p>',
            $this->clean('<h1>Big Title</h1><p><b>bold</b> and <i>italic</i></p>'),
        );
    }

    public function test_disallowed_embeds_and_scripts_are_removed_entirely(): void
    {
        $this->assertSame(
            '<p>Safe text</p>',
            $this->clean('<p>Safe text</p><script>alert(1)</script><iframe src="https://x.test"></iframe><img src="x.jpg">'),
        );
    }

    public function test_tables_unwrap_but_their_text_survives(): void
    {
        $out = $this->clean('<table><tr><td>Cell one</td><td>Cell two</td></tr></table>');

        $this->assertStringNotContainsString('<table', $out);
        $this->assertStringContainsString('Cell one', $out);
        $this->assertStringContainsString('Cell two', $out);
    }

    public function test_links_keep_safe_hrefs_and_lose_everything_else(): void
    {
        $this->assertSame(
            '<p><a href="https://uams.edu/x">good</a> <a href="mailto:a@b.test">mail</a></p>',
            $this->clean('<p><a href="https://uams.edu/x" target="_blank" onclick="x()" style="color:red">good</a> <a href="mailto:a@b.test">mail</a></p>'),
        );
    }

    public function test_javascript_href_unwraps_the_link(): void
    {
        $this->assertSame('<p>click me</p>', $this->clean('<p><a href="javascript:alert(1)">click me</a></p>'));
    }

    public function test_lists_and_blockquote_survive(): void
    {
        $html = '<ul><li>One</li><li>Two</li></ul><blockquote><p>Quoted</p></blockquote>';

        $this->assertSame($html, $this->clean($html));
    }

    public function test_divs_and_spans_unwrap(): void
    {
        $this->assertSame(
            '<p>Hello world</p>',
            $this->clean('<div><p><span class="x"><font color="red">Hello</font></span> world</p></div>'),
        );
    }

    public function test_blank_input_returns_null(): void
    {
        $this->assertNull($this->clean(null));
        $this->assertNull($this->clean('  '));
        $this->assertNull($this->clean('<div></div>'));
    }
}
