<?php

namespace ndsigned\contenttranslate\providers;

/**
 * Used when no API key is set: marks text instead of translating it, so the flow can be tested for free.
 */
class FakeProvider implements ProviderInterface
{
    public function translate(array $texts, ?string $sourceLang, string $targetLang, bool $html): array
    {
        return array_map(function(string $text) use ($targetLang, $html) {
            $tag = "[$targetLang] ";
            if ($html) {
                // Tag the first text node so the markup stays valid.
                return preg_replace('/>([^<\s][^<]*)/u', '>' . $tag . '$1', $text, 1) ?? $text;
            }
            return $tag . $text;
        }, $texts);
    }
}
