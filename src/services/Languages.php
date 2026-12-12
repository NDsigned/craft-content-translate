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
        // DeepL source codes have no regional variant (EN, not EN-GB)
        return $this->base($this->targetCode($site) ?? $site->language);
    }

    public function targetCode(Site $site): ?string
    {
        $override = Plugin::getInstance()->getSettings()->languageOverrides[$site->handle] ?? null;
        if ($override && in_array(strtoupper($override), $this->allTargets(), true)) {
            return strtoupper($override);
        }
        return $this->autoTargetCode($site);
    }

    /** The DeepL target code picked from the site's language alone, ignoring overrides. */
    public function autoTargetCode(Site $site): ?string
    {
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

    /**
     * Every DeepL target code with a readable name, for the settings screen.
     * @return array<string,string> code => label
     */
    public function targetOptions(): array
    {
        $options = [];
        foreach ($this->allTargets() as $code) {
            $options[$code] = $this->label($code) . " ($code)";
        }
        asort($options);
        return $options;
    }

    public function label(string $code): string
    {
        $locale = match ($code) {
            'ZH-HANS' => 'zh-Hans', 'ZH-HANT' => 'zh-Hant', 'ES-419' => 'es-419',
            default => strtolower($code),
        };
        try {
            return \Craft::$app->getI18n()->getLocaleById($locale)->getDisplayName(\Craft::$app->language);
        } catch (\Throwable) {
            return $code;
        }
    }

    /** @return string[] */
    private function allTargets(): array
    {
        $bases = array_diff(self::TARGETS, array_keys(self::DEFAULT_VARIANT));
        return array_merge($bases, self::VARIANTS);
    }

    private function base(string $language): string
    {
        $base = strtoupper(explode('-', str_replace('_', '-', $language))[0]);
        return self::ALIASES[$base] ?? $base;
    }
}
