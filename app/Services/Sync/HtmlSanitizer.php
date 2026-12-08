<?php

declare(strict_types=1);

// cspell:ignore webcal NOERROR NOWARNING PCRE vbscript

namespace App\Services\Sync;

/**
 * Auto-fix layer for synced/pasted content (PLAN §6 Layer 2). The input comes
 * from outside, so this is an allowlist: unknown tags are unwrapped, active
 * content goes with everything in it, and URLs keep only safe schemes. What it
 * can't auto-fix (missing alt, bad link text) still fails the checks and lands
 * in the remediation queue. `iframe` and `video` stay so the gate can hold
 * them for captions.
 */
class HtmlSanitizer
{
    private const array ALLOWED = [
        'p', 'br', 'hr', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'sup', 'sub', 'pre', 'code',
        'a', 'ul', 'ol', 'li', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'img', 'figure', 'figcaption',
        'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'iframe', 'video', 'audio',
        'source', 'track', 'del', 'ins', 'mark', 'small', 'abbr', 'cite', 'q', 'address', 'dl', 'dt', 'dd',
        'section', 'article', 'header', 'footer',
    ];

    /** Gone with their content: active content, and text some libxml builds write back unescaped. */
    private const array REMOVE = [
        'script', 'style',
        // Void element: unwrapping it gives the same output as removing it.
        // @pest-mutate-ignore: RemoveArrayItem
        'meta',
        // Void element: unwrapping it gives the same output as removing it.
        // @pest-mutate-ignore: RemoveArrayItem
        'link',
        'title', 'xml', 'applet', 'svg', 'math', 'template',
        'textarea', 'noscript', 'noembed', 'noframes', 'xmp', 'plaintext',
    ];

    private const array KEEP_ATTRS = ['href', 'src', 'alt', 'title', 'colspan', 'rowspan', 'scope'];

    /** Schemes `sanitizeLink()` refuses. */
    private const array SCRIPT_SCHEMES = ['javascript', 'data', 'vbscript'];

    /** URL schemes kept per attribute. A URL with no scheme is relative and stays. */
    private const array SCHEMES = ['href' => ['http', 'https', 'mailto', 'tel', 'sms', 'geo', 'webcal'], 'src' => ['http', 'https']];

    /**
     * For a stored or imported field that may be HTML or plain text. A value
     * that opens no tag is returned as it is, so plain text is not wrapped.
     */
    public function sanitizeMarkup(?string $value): ?string
    {
        if ($value === null || ! $this->opensTag($value)) {
            return $value;
        }

        // `Name <a@b.edu>` and `<https://...>` are text, but a parser reads them as tags and drops them.
        // preg_replace fails only on a PCRE error, which a pattern without `u` cannot be given here, so the cast changes nothing.
        // @pest-mutate-ignore: RemoveStringCast
        $kept = (string) preg_replace('#<((?:https?://|mailto:)[^\s<>"\']*|[^\s<>"\'=/!?]+@[^\s<>"\'=/]+)>#i', '&lt;$1&gt;', $value);

        return $this->opensTag($kept) ? $this->sanitize($kept) : $kept;
    }

    /**
     * A stored link target, or null when following it could run script. Other
     * schemes stay: meeting apps have their own, and what was typed into the
     * field is not always a URL.
     */
    public function sanitizeLink(?string $url): ?string
    {
        return $url !== null && in_array($this->scheme($url), self::SCRIPT_SCHEMES, true) ? null : $url;
    }

    private function opensTag(string $value): bool
    {
        return preg_match('#<[a-z/!?]#i', $value) === 1;
    }

    public function sanitize(?string $html): ?string
    {
        if (blank($html)) {
            return $html;
        }

        // Plain text in, plain text out — wrapped as a paragraph.
        if ($html === strip_tags($html)) {
            return '<p>'.nl2br(e(trim($html))).'</p>';
        }

        // Strip Word/Outlook pseudo-namespaced tags before DOMDocument sees
        // them. On some libxml builds (Ubuntu CI), `<o:p>` is parsed as a
        // plain `p`, so the name()='o:p' XPath drop below never matches and
        // empty nested paragraphs survive.
        $html = preg_replace(
            '#</?[a-z]+:\w+[^>]*>#i',
            '',
            $html
        ) ?? $html;

        $wrapped = '<?xml encoding="utf-8"?><body>'.$html;
        // The closing tag changes how libxml reads unterminated input.
        $wrapped .= '</body>';

        $doc = new \DOMDocument;
        @$doc->loadHTML($wrapped, LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $doc->getElementsByTagName('body')->item(0)
            ?? throw new \LogicException('The wrapped markup always has a body element.');
        $this->walk($body);

        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out) ?: null;
    }

    private function walk(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if (! $child instanceof \DOMElement) {
                // Text stays; comments, processing instructions and the rest go.
                if (! $child instanceof \DOMText) {
                    $node->removeChild($child);
                }

                continue;
            }

            // libxml's HTML parser already lowercases names.
            // @pest-mutate-ignore: UnwrapStrtolower
            $tag = strtolower($child->nodeName);

            // A name with a colon is only unwrapped: libxml reads `<https://...>` in
            // plain text as such a tag, and it swallows everything after it.
            if (in_array($tag, self::REMOVE, true)) {
                $node->removeChild($child);

                continue;
            }

            // Children first, so whatever gets lifted is already clean.
            $this->walk($child);

            if (! in_array($tag, self::ALLOWED, true)) {
                foreach (iterator_to_array($child->childNodes) as $moved) {
                    $node->insertBefore($moved, $child);
                }

                $node->removeChild($child);

                continue;
            }

            // A frame's fallback content is raw text to a browser.
            if ($tag === 'iframe') {
                $child->textContent = '';
            }

            $this->scrubAttributes($child);
        }
    }

    private function scrubAttributes(\DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attr) {
            // libxml's HTML parser already lowercases names.
            // @pest-mutate-ignore: UnwrapStrtolower
            $name = strtolower($attr->name);

            if (! in_array($name, self::KEEP_ATTRS, true) || ! $this->safeUrl($name, $attr->value)) {
                // By node: `removeAttribute()` cannot find `xmlns` by name.
                $element->removeAttributeNode($attr);
            }
        }
    }

    private function safeUrl(string $name, string $value): bool
    {
        if (! isset(self::SCHEMES[$name])) {
            return true;
        }

        $scheme = $this->scheme($value);

        return $scheme === null || in_array($scheme, self::SCHEMES[$name], true);
    }

    /** The scheme a browser would read from a URL, in lowercase, or null for a relative one. */
    private function scheme(string $value): ?string
    {
        // Browsers ignore control characters and spaces inside a scheme.
        $stripped = preg_replace('/[\x00-\x20]+/', '', $value);
        // The fallback needs a PCRE failure, which a byte pattern without `u` cannot be given here.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        $url = $stripped ?? '';

        return preg_match('/^([a-z][a-z0-9+.\-]*):/i', $url, $match) === 1 ? strtolower($match[1]) : null;
    }
}
