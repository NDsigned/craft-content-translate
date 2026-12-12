<?php

namespace ndsigned\contenttranslate\support;

/**
 * How a source site is named in buttons and menus. Site names are free text ("Café Wu", "UK shop"), so the
 * site's language is added in brackets, unless the name already makes it clear ("Nederlands", "Café Wu (EN)").
 */
final class SiteLabel
{
    /**
     * @param string $name The site's name
     * @param string $language The site's language (e.g. nl-NL)
     * @param string $displayLocale The language the label is shown in (the user's control panel language)
     */
    public static function format(string $name, string $language, string $displayLocale): string
    {
        $languageName = \Locale::getDisplayLanguage($language, $displayLocale);
        if (!$languageName || self::mentionsLanguage($name, $language, $displayLocale)) {
            return $name;
        }
        return sprintf('%s (%s)', $name, self::ucfirst($languageName));
    }

    private static function mentionsLanguage(string $name, string $language, string $displayLocale): bool
    {
        $code = strtolower(\Locale::getPrimaryLanguage($language));
        // The language code as a word: "Café Wu (EN)", "en-GB site", "Shop NL"
        if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($code, '/') . '(?![\p{L}\p{N}])/iu', $name)) {
            return true;
        }
        // The language's name in the user's language, in itself, or in English: "Nederlands", "Dutch site"
        foreach (array_unique([$displayLocale, $language, 'en']) as $in) {
            $languageName = \Locale::getDisplayLanguage($language, $in);
            if ($languageName && mb_stripos($name, $languageName) !== false) {
                return true;
            }
        }
        return false;
    }

    private static function ucfirst(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }
}
