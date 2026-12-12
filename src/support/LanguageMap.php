<?php

namespace ndsigned\contenttranslate\support;

/**
 * Maps Craft language IDs (e.g. "en-GB", "nl", "pt-BR") to DeepL language codes. No Craft dependencies.
 */
final class LanguageMap
{
    /** DeepL target codes that carry a regional variant. */
    public const VARIANTS = ['EN-GB', 'EN-US', 'PT-BR', 'PT-PT', 'ES-419', 'ZH-HANS', 'ZH-HANT'];

    /** Default variant when the site has none, or one DeepL doesn't know. */
    public const DEFAULT_VARIANT = ['EN' => 'EN-GB', 'PT' => 'PT-PT', 'ZH' => 'ZH-HANS'];

    public const TARGETS = [
        'AR', 'BG', 'CS', 'DA', 'DE', 'EL', 'ES', 'ET', 'FI', 'FR', 'HE', 'HU', 'ID', 'IT', 'JA', 'KO',
        'LT', 'LV', 'NB', 'NL', 'PL', 'RO', 'RU', 'SK', 'SL', 'SV', 'TH', 'TR', 'UK', 'VI',
    ];

    public const ALIASES = ['NO' => 'NB', 'NN' => 'NB', 'IW' => 'HE'];

    /** Target code for a language, honouring a valid override. Null when DeepL can't translate into it. */
    public static function target(string $language, ?string $override = null): ?string
    {
        if ($override && in_array(strtoupper($override), self::allTargets(), true)) {
            return strtoupper($override);
        }
        return self::autoTarget($language);
    }

    /** Target code from the language alone. */
    public static function autoTarget(string $language): ?string
    {
        $full = strtoupper(str_replace('_', '-', $language));
        if (in_array($full, self::VARIANTS, true)) {
            return $full;
        }
        if ($full === 'ZH-TW' || $full === 'ZH-HK') {
            return 'ZH-HANT';
        }
        $base = self::base($language);
        if (isset(self::DEFAULT_VARIANT[$base])) {
            return self::DEFAULT_VARIANT[$base];
        }
        if (str_starts_with($full, 'ES-') && $full !== 'ES-ES') {
            return 'ES-419';
        }
        return in_array($base, self::TARGETS, true) ? $base : null;
    }

    /** DeepL source codes have no regional variant (EN, not EN-GB). */
    public static function source(string $language, ?string $override = null): string
    {
        return self::base(self::target($language, $override) ?? $language);
    }

    /** @return string[] Every code DeepL accepts as a target */
    public static function allTargets(): array
    {
        return array_values(array_merge(array_diff(self::TARGETS, array_keys(self::DEFAULT_VARIANT)), self::VARIANTS));
    }

    /** ICU locale ID for a DeepL code, for display names. */
    public static function localeId(string $code): string
    {
        return match ($code) {
            'ZH-HANS' => 'zh-Hans', 'ZH-HANT' => 'zh-Hant', 'ES-419' => 'es-419',
            default => strtolower($code),
        };
    }

    public static function base(string $language): string
    {
        $base = strtoupper(explode('-', str_replace('_', '-', $language))[0]);
        return self::ALIASES[$base] ?? $base;
    }
}
