<?php

namespace ndsigned\contenttranslate\providers;

interface ProviderInterface
{
    /**
     * @param string[] $texts
     * @return string[] translations, same order and keys as $texts
     */
    public function translate(array $texts, ?string $sourceLang, string $targetLang, bool $html): array;

    /**
     * Which language each text is written in, as an upper-case language code without region ("EN", "DE"),
     * or null when that can't be told.
     *
     * @param string[] $texts plain text
     * @return array<array-key,string|null> same keys as $texts
     */
    public function detect(array $texts, string $targetLang): array;
}
