<?php

namespace ndsigned\contenttranslate\providers;

interface ProviderInterface
{
    /**
     * @param string[] $texts
     * @return string[] translations, same order and keys as $texts
     */
    public function translate(array $texts, ?string $sourceLang, string $targetLang, bool $html): array;
}
