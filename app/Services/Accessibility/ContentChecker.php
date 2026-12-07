<?php

declare(strict_types=1);

namespace App\Services\Accessibility;

use App\Models\Event;

/**
 * Layer-2 WCAG 2.2 AA content gate (PLAN §6, decision D4: hard block, no override).
 *
 * Runs automated, objective checks against an event's own content. Failures
 * block publication with messages written for event organizers, not auditors.
 * Platform-level conformance (Layer 1) is CI's job; this class judges content.
 */
class ContentChecker
{
    public function check(Event $event): CheckResult
    {
        $result = new CheckResult;

        $this->checkImages($event, $result);

        foreach (['description' => 'Description', 'online_instructions' => 'Online instructions'] as $field => $label) {
            if (filled($event->{$field})) {
                // Both fields are string columns; the cast guards a value of another type.
                // @pest-mutate-ignore: RemoveStringCast
                $this->checkHtml((string) $event->{$field}, $label, $result);
            }
        }

        $this->checkLinkUrl($event, $result);

        return $result;
    }

    private function checkImages(Event $event, CheckResult $result): void
    {
        foreach ($event->images as $image) {
            if (! $image->is_decorative && blank($image->alt)) {
                $result->fail(
                    'image_alt',
                    '1.1.1',
                    "The image \"{$image->filename}\" needs alt text describing what it shows — or mark it decorative if it adds no information.",
                );
            }
        }
    }

    private function checkHtml(string $html, string $label, CheckResult $result): void
    {
        $doc = new \DOMDocument;
        // cspell:ignore NOERROR NOWARNING (names of PHP constants)
        // Changing the operator makes a test fail when the file is edited by hand, but the mutation run on Actions
        // maps no test to this line and reports the mutant untested (main run 47728518764, PR 141 changed-files job).
        // @pest-mutate-ignore: BitwiseOrToBitwiseAnd
        $parserFlags = LIBXML_NOERROR | LIBXML_NOWARNING;
        @$doc->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>', $parserFlags);
        $xpath = new \DOMXPath($doc);

        // 1.3.1 — heading structure: no skipped levels; detail pages own h1/h2,
        // so content headings must start at h3 or lower.
        $levels = [];
        foreach ($this->elements($xpath, '//h1|//h2|//h3|//h4|//h5|//h6') as $h) {
            // A digit string compares and adds the same as the integer.
            // @pest-mutate-ignore: RemoveIntegerCast
            $levels[] = (int) substr($h->nodeName, 1);
        }

        if ($levels !== []) {
            if (min($levels) <= 2) {
                $result->fail('heading_level', '1.3.1', "{$label}: use Heading 3 or smaller — Heading 1 and 2 are reserved for the page title and sections.");
            }

            $prev = null;
            foreach ($levels as $level) {
                if ($prev !== null && $level > $prev + 1) {
                    $result->fail('heading_skip', '1.3.1', "{$label}: heading levels skip from h{$prev} to h{$level}; don't skip levels.");
                    break;
                }

                $prev = $level;
            }
        }

        // 2.4.4 — links must have text, and the text must mean something.
        $meaningless = ['click here', 'here', 'read more', 'more', 'link', 'this link', 'learn more'];
        foreach ($this->elements($xpath, '//a') as $a) {
            $text = trim(preg_replace('/\s+/', ' ', $a->textContent) ?? throw new \LogicException('The whitespace pattern is valid.'));
            $hasImgAlt = false;
            /** @var \DOMElement $img an `img` element, from the query */
            foreach ($this->elements($xpath, './/img[@alt]', $a) as $img) {
                $hasImgAlt = $hasImgAlt || trim($img->getAttribute('alt')) !== '';
            }

            if ($text === '' && ! $hasImgAlt) {
                $result->fail('empty_link', '2.4.4', "{$label}: a link has no text. Screen readers announce it as just \"link\".");
            } elseif (in_array(mb_strtolower($text), $meaningless, true)) {
                $result->fail('link_text', '2.4.4', "{$label}: link text \"{$text}\" doesn't say where it goes. Use the destination's name (e.g. \"event registration form\").");
            } elseif (preg_match('#^https?://\S{40,}$#', $text)) {
                $result->fail('link_url_text', '2.4.4', "{$label}: a long raw URL is used as link text. Replace it with words describing the destination.");
            }
        }

        // 1.1.1 — inline images inside rich text need alt or explicit alt="".
        foreach ($this->elements($xpath, '//img[not(@alt)]') as $_) {
            $result->fail('inline_image_alt', '1.1.1', "{$label}: an embedded image is missing alt text (use empty alt for decorative images).");
        }

        // 1.3.1 — data tables need header cells.
        foreach ($this->elements($xpath, '//table[not(.//th)]') as $_) {
            $result->fail('table_headers', '1.3.1', "{$label}: a table has no header cells. Add header rows, or present the content as text if it's not tabular data.");
        }

        // 1.4.x — inline color styling: stripped policy (PLAN §8 open question
        // defaulted to strict: color comes from the theme, not from content).
        /** @var \DOMElement $node an element, from the query */
        foreach ($this->elements($xpath, '//*[@style]') as $node) {
            if (preg_match('/(?<![-\w])color\s*:/i', $node->getAttribute('style'))) {
                $result->fail('inline_color', '1.4.3', "{$label}: remove custom text colors — theme colors meet contrast requirements; custom ones usually don't.");
                break;
            }
        }

        // 1.2.x — media embeds need caption attestation (no automated way to
        // verify captions; require the human assertion).
        foreach ($this->elements($xpath, '//iframe|//video') as $_) {
            $result->fail('media_captions', '1.2.2', "{$label}: embedded media requires captions. Confirm captions exist by re-adding the embed through the editor's media dialog.");
            break;
        }
    }

    private function checkLinkUrl(Event $event, CheckResult $result): void
    {
        // The column is a string; the cast guards a value of another type.
        // @pest-mutate-ignore: RemoveStringCast
        if (filled($event->online_url) && ! preg_match('#^https?://#i', (string) $event->online_url)) {
            $result->fail('online_url', '2.4.4', 'The online-event URL must be a full link starting with https://.');
        }
    }

    /**
     * The elements an XPath expression matches. `DOMXPath::query()` returns
     * false only for a malformed expression, and every expression here is a
     * constant that selects elements.
     *
     * @return \DOMNodeList<\DOMElement>
     */
    private function elements(\DOMXPath $xpath, string $expression, ?\DOMNode $context = null): \DOMNodeList
    {
        /** @var \DOMNodeList<\DOMElement> $elements */
        $elements = $xpath->query($expression, $context);

        return $elements;
    }
}
