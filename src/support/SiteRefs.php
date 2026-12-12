<?php

namespace ndsigned\contenttranslate\support;

/**
 * Rewrites Craft reference tags that point at one site so they point at another, e.g. a CKEditor link
 * href="{entry:12@1:url||https://example.com/nl/page}" becomes "{entry:12@2:url||https://example.com/en/page}".
 * No Craft dependencies: the caller says whether the element exists on the new site and what its URL is.
 */
final class SiteRefs
{
    private const PATTERN = '/\{(?<handle>[a-zA-Z]\w*):(?<id>\d+)@(?<site>\d+):(?<attr>\w+)(?:\|\|(?<fallback>[^}]*))?\}/';

    /**
     * @param callable(string $handle, int $id): (string|false|null) $lookup The element's URL on the new site,
     *        null when it exists there without a URL, false when it doesn't exist there (the tag is then left alone).
     */
    public static function retarget(string $text, int $fromSiteId, int $toSiteId, callable $lookup): string
    {
        if ($fromSiteId === $toSiteId || !str_contains($text, '@' . $fromSiteId . ':')) {
            return $text;
        }
        return preg_replace_callback(self::PATTERN, function(array $m) use ($fromSiteId, $toSiteId, $lookup): string {
            if ((int)$m['site'] !== $fromSiteId) {
                return $m[0];
            }
            $url = $lookup($m['handle'], (int)$m['id']);
            if ($url === false) {
                return $m[0];
            }
            $tag = sprintf('{%s:%s@%d:%s', $m['handle'], $m['id'], $toSiteId, $m['attr']);
            if (isset($m['fallback']) && $m['fallback'] !== '') {
                // The fallback is only used when the element is gone, and it sits inside an HTML attribute.
                $tag .= '||' . ($url !== null && $url !== '' ? htmlspecialchars($url, ENT_QUOTES | ENT_HTML5, 'UTF-8', false) : $m['fallback']);
            }
            return $tag . '}';
        }, $text) ?? $text;
    }
}
