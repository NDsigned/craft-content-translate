<?php

namespace quicktranslate\services;

use craft\models\Site;
use quicktranslate\Plugin;
use yii\base\Component;

/**
 * Maps a Craft site's language (e.g. "en-GB", "nl", "pt-BR") to DeepL language codes.
 */
class Languages extends Component
{
    /** DeepL target codes that carry a regional variant. */
    private const VARIANTS = ['EN-GB', 'EN-US', 'PT-BR', 'PT-PT', 'ES-419', 'ZH-HANS', 'ZH-HANT'];

    /** Default variant when the site has none, or one DeepL doesn't know. */
    private const DEFAULT_VARIANT = ['EN' => 'EN-GB', 'PT' => 'PT-PT', 'ZH' => 'ZH-HANS'];

    private const TARGETS = [
        'AR', 'BG', 'CS', 'DA', 'DE', 'EL', 'ES', 'ET', 'FI', 'FR', 'HE', 'HU', 'ID', 'IT', 'JA', 'KO',
        'LT', 'LV', 'NB', 'NL', 'PL', 'RO', 'RU', 'SK', 'SL', 'SV', 'TH', 'TR', 'UK', 'VI',
    ];

    private const ALIASES = ['NO' => 'NB', 'NN' => 'NB', 'IW' => 'HE'];

    public function sourceCode(Site $site): string
    {
        return $this->base($site->language);
    }

    public function targetCode(Site $site): ?string
    {
        $override = Plugin::getInstance()->getSettings()->languageOverrides[$site->handle] ?? null;
        if ($override) {
            return strtoupper($override);
        }

        $full = strtoupper(str_replace('_', '-', $site->language));
        if (in_array($full, self::VARIANTS, true)) {
            return $full;
        }
        if ($full === 'ZH-TW' || $full === 'ZH-HK') {
            return 'ZH-HANT';
        }
        $base = $this->base($site->language);
        if (isset(self::DEFAULT_VARIANT[$base])) {
            return self::DEFAULT_VARIANT[$base];
        }
        if (str_starts_with($full, 'ES-') && $full !== 'ES-ES') {
            return 'ES-419';
        }
        return in_array($base, self::TARGETS, true) ? $base : null;
    }

    /** Same target language = nothing to translate (e.g. two regional sites both in nl). */
    public function sameLanguage(Site $a, Site $b): bool
    {
        return $this->targetCode($a) !== null && $this->targetCode($a) === $this->targetCode($b);
    }

    private function base(string $language): string
    {
        $base = strtoupper(explode('-', str_replace('_', '-', $language))[0]);
        return self::ALIASES[$base] ?? $base;
    }
}
