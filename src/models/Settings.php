<?php

namespace ndsigned\contenttranslate\models;

use craft\base\Model;
use craft\helpers\App;

class Settings extends Model
{
    /** DeepL API key, or an environment variable reference like $DEEPL_API_KEY. Empty = fake provider (sandbox). */
    public string $apiKey = '';

    /**
     * Per-site overrides of the target language code, keyed by site handle, e.g. ['en' => 'EN-US'].
     * @var array<string,string>
     */
    public array $languageOverrides = [];

    public function setAttributes($values, $safeOnly = true): void
    {
        if (isset($values['languageOverrides']) && is_array($values['languageOverrides'])) {
            $values['languageOverrides'] = array_filter($values['languageOverrides'], fn($v) => is_string($v) && $v !== '');
        }
        parent::setAttributes($values, $safeOnly);
    }

    public function getParsedApiKey(): string
    {
        $key = trim((string)App::parseEnv($this->apiKey));
        // An env var reference that isn't set comes back unchanged: treat it as "no key".
        return str_starts_with($key, '$') ? '' : $key;
    }
}
