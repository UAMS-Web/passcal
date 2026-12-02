<?php

declare(strict_types=1);

namespace App\Services\Sync;

/**
 * Auto-fix layer for synced/pasted content (PLAN §6 Layer 2): strips what can
 * be stripped safely (scripts, inline styles, Word/Outlook cruft) so the a11y
 * gate judges substance — what it can't auto-fix (missing alt, bad link text)
 * still fails the checks and lands in the remediation queue.
 */
class HtmlSanitizer
{
    private const array DROP_TAGS = ['script', 'style', 'meta', 'link', 'o:p', 'xml'];

    private const array KEEP_ATTRS = ['href', 'src', 'alt', 'title', 'colspan', 'rowspan', 'scope'];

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

        $doc = new \DOMDocument;
        @$doc->loadHTML(
            '<?xml encoding="utf-8"?><body>'.$html.'</body>',
            LIBXML_NOERROR | LIBXML_NOWARNING,
        );
        $xpath = new \DOMXPath($doc);

        foreach (self::DROP_TAGS as $tag) {
            // name()= form handles Word/Outlook pseudo-namespaced tags like o:p,
            // which a bare //o:p XPath would treat as an undefined namespace.
            foreach (iterator_to_array($xpath->query("//*[name()='{$tag}']")) as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        foreach (iterator_to_array($xpath->query('//*')) as $node) {
            foreach (iterator_to_array($node->attributes ?? []) as $attr) {
                $name = strtolower($attr->name);
                if (str_starts_with($name, 'on') || ! in_array($name, self::KEEP_ATTRS, true)) {
                    $node->removeAttribute($attr->name);
                }
            }
        }

        $body = $doc->getElementsByTagName('body')->item(0);
        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out) ?: null;
    }
}
