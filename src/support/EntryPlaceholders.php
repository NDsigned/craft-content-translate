<?php

namespace ndsigned\contenttranslate\support;

/**
 * Stand-ins for CKEditor's <craft-entry> tags while HTML goes through a translator. No Craft dependencies.
 */
final class EntryPlaceholders
{
    public static function placeholder(int $i): string
    {
        return sprintf('<ct-entry i="%d"></ct-entry>', $i);
    }

    public static function entryTag(int $id): string
    {
        return sprintf('<craft-entry data-entry-id="%d">&nbsp;</craft-entry>', $id);
    }

    /**
     * Puts <craft-entry> tags back. Placeholders without an ID (entry gone) are dropped.
     *
     * @param array<int,int> $ids Placeholder number => nested entry ID
     */
    public static function restore(string $html, array $ids): string
    {
        $html = preg_replace_callback('/<ct-entry\s+i="(\d+)"\s*>\s*<\/ct-entry>/i', function(array $m) use ($ids) {
            $id = $ids[(int)$m[1]] ?? null;
            return $id ? self::entryTag($id) : '';
        }, $html);

        // Translators sometimes wrap a block-level placeholder in a paragraph
        return preg_replace('#<p>\s*(<craft-entry [^>]+>&nbsp;</craft-entry>)\s*</p>#i', '$1', $html);
    }
}
