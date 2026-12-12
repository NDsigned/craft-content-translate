<?php

namespace ndsigned\contenttranslate\tests\unit;

use ndsigned\contenttranslate\support\LanguageMap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LanguageMapTest extends TestCase
{
    public static function autoTargets(): array
    {
        return [
            'plain base' => ['nl', 'NL'],
            'regional variant DeepL knows' => ['en-GB', 'EN-GB'],
            'US English' => ['en-US', 'EN-US'],
            'English without region' => ['en', 'EN-GB'],
            'English region DeepL lacks' => ['en-AU', 'EN-GB'],
            'Portuguese default' => ['pt', 'PT-PT'],
            'Brazilian Portuguese' => ['pt-BR', 'PT-BR'],
            'Chinese default' => ['zh', 'ZH-HANS'],
            'Taiwan Chinese' => ['zh-TW', 'ZH-HANT'],
            'Hong Kong Chinese' => ['zh-HK', 'ZH-HANT'],
            'Latin American Spanish' => ['es-MX', 'ES-419'],
            'Spain Spanish' => ['es-ES', 'ES'],
            'Spanish without region' => ['es', 'ES'],
            'German with region' => ['de-CH', 'DE'],
            'underscore separator' => ['fr_BE', 'FR'],
            'Norwegian' => ['no', 'NB'],
            'Nynorsk' => ['nn', 'NB'],
            'old Hebrew code' => ['iw', 'HE'],
            'lowercase input' => ['sv-se', 'SV'],
            'unsupported language' => ['cy', null],
        ];
    }

    #[DataProvider('autoTargets')]
    public function testAutoTarget(string $language, ?string $expected): void
    {
        $this->assertSame($expected, LanguageMap::autoTarget($language));
    }

    public function testValidOverrideWins(): void
    {
        $this->assertSame('EN-US', LanguageMap::target('en-GB', 'EN-US'));
        $this->assertSame('EN-US', LanguageMap::target('en-GB', 'en-us'));
    }

    public function testInvalidOrEmptyOverrideIsIgnored(): void
    {
        $this->assertSame('EN-GB', LanguageMap::target('en-GB', 'XX'));
        $this->assertSame('EN-GB', LanguageMap::target('en-GB', ''));
        $this->assertSame('EN-GB', LanguageMap::target('en-GB', null));
        // bare EN isn't a DeepL target (it needs a variant)
        $this->assertSame('EN-GB', LanguageMap::target('en-GB', 'EN'));
    }

    public function testOverrideCanMakeUnsupportedLanguageTranslatable(): void
    {
        $this->assertSame('FR', LanguageMap::target('br', 'FR'));
    }

    public static function sources(): array
    {
        return [
            ['en-GB', null, 'EN'],
            ['en-US', null, 'EN'],
            ['pt-BR', null, 'PT'],
            ['zh-TW', null, 'ZH'],
            ['es-MX', null, 'ES'],
            ['nl', null, 'NL'],
            ['no', null, 'NB'],
            ['en-GB', 'EN-US', 'EN'],
            ['br', 'FR', 'FR'],
            ['cy', null, 'CY'],
        ];
    }

    #[DataProvider('sources')]
    public function testSourceHasNoVariant(string $language, ?string $override, string $expected): void
    {
        $this->assertSame($expected, LanguageMap::source($language, $override));
    }

    public function testAllTargets(): void
    {
        $targets = LanguageMap::allTargets();
        $this->assertContains('EN-US', $targets);
        $this->assertContains('NL', $targets);
        $this->assertContains('ES', $targets);
        $this->assertContains('ES-419', $targets);
        foreach (['EN', 'PT', 'ZH'] as $bare) {
            $this->assertNotContains($bare, $targets, "$bare needs a variant");
        }
        $this->assertSame($targets, array_values(array_unique($targets)));
    }

    public function testLocaleId(): void
    {
        $this->assertSame('zh-Hans', LanguageMap::localeId('ZH-HANS'));
        $this->assertSame('es-419', LanguageMap::localeId('ES-419'));
        $this->assertSame('en-gb', LanguageMap::localeId('EN-GB'));
        $this->assertSame('nl', LanguageMap::localeId('NL'));
    }
}
