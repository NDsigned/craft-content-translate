<?php

namespace ndsigned\contenttranslate\support;

/**
 * Packs a Link field's texts (label, title text, ARIA label) into separate paragraphs of one HTML string, so they are translated as
 * one field in one request, and unpacks DeepL's answer again. No Craft dependencies.
 */
final class LinkTexts
{
    public const PARTS = ['label', 'title', 'ariaLabel'];

    /** @param array<string, string|null> $texts */
    public static function pack(array $texts): string
    {
        $html = '';
        foreach (self::PARTS as $part) {
            $text = trim((string)($texts[$part] ?? ''));
            if ($text !== '') {
                $html .= sprintf('<p data-ct-part="%s">%s</p>', $part, htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }
        return $html;
    }

    /** @return array<string, string> */
    public static function unpack(string $html): array
    {
        $out = [];
        preg_match_all('/<p data-ct-part="(\w+)">(.*?)<\/p>/su', $html, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $part, $text]) {
            if (in_array($part, self::PARTS, true)) {
                $out[$part] = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }
        return $out;
    }
}
