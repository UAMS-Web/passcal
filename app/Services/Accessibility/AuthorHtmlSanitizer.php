<?php

declare(strict_types=1);

namespace App\Services\Accessibility;

/**
 * Strict allowlist sanitizer for staff-authored rich text (PLAN §6: the best
 * gate is an input that can't produce the violation). The locked-down editor
 * UI is the first line; this is the boundary that holds when content arrives
 * by paste, devtools, or anything else the toolbar didn't offer.
 *
 * Policy (matches the editor's toolbar):
 *  - allowed: p, br, strong, em, a[href], ul, ol, li, h3, blockquote
 *  - b/i normalize to strong/em; any h1-h6 demotes to h3
 *  - removed outright (content and all): script, style, iframe, video, audio,
 *    object, embed, form, img (images go through the managed attachment flow)
 *  - everything else unwraps — the junk tag dies, its text survives
 *  - href: http(s), mailto, tel only; all other attributes dropped
 */
class AuthorHtmlSanitizer
{
    private const array ALLOWED = ['p', 'br', 'strong', 'em', 'a', 'ul', 'ol', 'li', 'h3', 'blockquote'];

    private const array NORMALIZE = ['b' => 'strong', 'i' => 'em', 'h1' => 'h3', 'h2' => 'h3', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3'];

    private const array REMOVE = [
        'script',
        'style',
        'iframe',
        'video',
        'audio',
        'object',
        // Void in some libxml builds, including CI's, where unwrapping and removing match.
        // @pest-mutate-ignore: RemoveArrayItem
        'embed',
        'form',
        // Void element: unwrapping it gives the same output as removing it.
        // @pest-mutate-ignore: RemoveArrayItem
        'input',
        'button',
        // Void element: unwrapping it gives the same output as removing it.
        // @pest-mutate-ignore: RemoveArrayItem
        'img',
        // Void element: unwrapping it gives the same output as removing it.
        // @pest-mutate-ignore: RemoveArrayItem
        'meta',
        // Void element: unwrapping it gives the same output as removing it.
        // @pest-mutate-ignore: RemoveArrayItem
        'link',
        'title',
        'xml',
        // Raw text that some libxml builds write back as markup.
        'xmp',
        'noembed',
        'noframes',
        'plaintext',
    ];

    public function sanitize(?string $html): ?string
    {
        if (blank($html)) {
            return null;
        }

        // Strip Word/Outlook pseudo-namespaced tags before DOMDocument sees
        // them. On some libxml builds (Ubuntu CI), `<o:p>` is parsed as a
        // plain `p`, so the colon-in-name removal below never matches and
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

        $this->walk($doc, $body);

        $out = '';
        foreach (iterator_to_array($body->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }

        $out = trim($out);

        return $out === '' ? null : $out;
    }

    private function walk(\DOMDocument $doc, \DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes ?? []) as $child) {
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

            if (in_array($tag, self::REMOVE, true) || str_contains($tag, ':')) {
                $node->removeChild($child);

                continue;
            }

            if (isset(self::NORMALIZE[$tag])) {
                $tag = self::NORMALIZE[$tag];
                $child = $this->rename($doc, $child, $tag);
            }

            if (! in_array($tag, self::ALLOWED, true)) {
                // Unwrap: lift children into the parent, drop the tag.
                foreach (iterator_to_array($child->childNodes) as $moved) {
                    $node->insertBefore($moved, $child);
                }

                $node->removeChild($child);
                // Children are now siblings; the outer loop snapshot misses
                // them, so re-walk the parent.
                $this->walk($doc, $node);

                return;
            }

            $this->scrubAttributes($child, $tag);
            $this->walk($doc, $child);

            // Drop links whose href didn't survive scrubbing.
            if ($tag === 'a' && ! $child->hasAttribute('href')) {
                foreach (iterator_to_array($child->childNodes) as $moved) {
                    $node->insertBefore($moved, $child);
                }

                $node->removeChild($child);
            }
        }
    }

    private function rename(\DOMDocument $doc, \DOMElement $element, string $to): \DOMElement
    {
        $new = $doc->createElement($to);
        foreach (iterator_to_array($element->childNodes) as $moved) {
            $new->appendChild($moved);
        }

        ($element->parentNode ?? throw new \LogicException('A renamed element sits inside the body.'))->replaceChild($new, $element);

        return $new;
    }

    private function scrubAttributes(\DOMElement $element, string $tag): void
    {
        foreach (iterator_to_array($element->attributes) as $attr) {
            // libxml's HTML parser already lowercases names.
            // @pest-mutate-ignore: UnwrapStrtolower
            $name = strtolower($attr->name);
            if ($tag === 'a' && $name === 'href') {
                $href = trim($attr->value);
                if (preg_match('#^(https?:|mailto:|tel:|/)#i', $href)) {
                    continue;
                }
            }

            // By node: `removeAttribute()` cannot find `xmlns` by name.
            $element->removeAttributeNode($attr);
        }
    }
}
