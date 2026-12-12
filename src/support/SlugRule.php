<?php

namespace ndsigned\contenttranslate\support;

/**
 * Decides whether a slug is still "automatic", so it may follow a translated title. No Craft dependencies.
 */
final class SlugRule
{
    /**
     * @param string $current The target's slug now
     * @param string|null $sourceSlug The source site's slug
     * @param string|null $fromPreviousTitle The slug the target's previous title would have produced
     */
    public static function isAutomatic(string $current, ?string $sourceSlug, ?string $fromPreviousTitle): bool
    {
        return $current === ''
            || str_starts_with($current, '__temp_')
            || ($sourceSlug !== null && $current === $sourceSlug)
            || ($fromPreviousTitle !== null && $fromPreviousTitle !== '' && $current === $fromPreviousTitle);
    }
}
