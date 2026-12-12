<?php

namespace ndsigned\contenttranslate\services;

use Craft;
use craft\models\Site;
use ndsigned\contenttranslate\Plugin;
use ndsigned\contenttranslate\support\LanguageMap;
use yii\base\Component;

/**
 * Maps a Craft site's language to DeepL language codes, honouring the per-site overrides in the settings.
 */
class Languages extends Component
{
    public function sourceCode(Site $site): string
    {
        return LanguageMap::source($site->language, $this->override($site));
    }

    public function targetCode(Site $site): ?string
    {
        return LanguageMap::target($site->language, $this->override($site));
    }

    /** The DeepL target code picked from the site's language alone, ignoring overrides. */
    public function autoTargetCode(Site $site): ?string
    {
        return LanguageMap::autoTarget($site->language);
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
        foreach (LanguageMap::allTargets() as $code) {
            $options[$code] = $this->label($code) . " ($code)";
        }
        asort($options);
        return $options;
    }

    public function label(string $code): string
    {
        try {
            return Craft::$app->getI18n()->getLocaleById(LanguageMap::localeId($code))->getDisplayName(Craft::$app->language);
        } catch (\Throwable) {
            return $code;
        }
    }

    private function override(Site $site): ?string
    {
        return Plugin::getInstance()->getSettings()->languageOverrides[$site->handle] ?? null;
    }
}
