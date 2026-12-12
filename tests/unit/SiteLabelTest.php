<?php

namespace ndsigned\contenttranslate\tests\unit;

use ndsigned\contenttranslate\support\SiteLabel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteLabelTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'brand name gets the language' => ['Café Wu', 'nl-NL', 'en', 'Café Wu (Dutch)'],
            'in the user\'s language' => ['Café Wu', 'nl-NL', 'nl', 'Café Wu (Nederlands)'],
            'German user' => ['Café Wu', 'en-GB', 'de', 'Café Wu (Englisch)'],
            'French user, capitalised' => ['Café Wu', 'de-DE', 'fr', 'Café Wu (Allemand)'],
            'code in brackets' => ['Café Wu (EN)', 'en-GB', 'nl', 'Café Wu (EN)'],
            'code as a word' => ['Shop NL', 'nl', 'en', 'Shop NL'],
            'regional code' => ['en-GB site', 'en-GB', 'en', 'en-GB site'],
            'language name in itself' => ['Nederlands', 'nl-NL', 'en', 'Nederlands'],
            'language name in English' => ['Dutch site', 'nl-NL', 'de', 'Dutch site'],
            'language name in the user\'s language' => ['Site néerlandais', 'nl-NL', 'fr', 'Site néerlandais'],
            'code inside a word is not a mention' => ['Kitelost Denmark', 'en-GB', 'en', 'Kitelost Denmark (English)'],
            'letters around the code' => ['Benelux', 'nl-NL', 'en', 'Benelux (Dutch)'],
        ];
    }

    #[DataProvider('cases')]
    public function testFormat(string $name, string $language, string $displayLocale, string $expected): void
    {
        self::assertSame($expected, SiteLabel::format($name, $language, $displayLocale));
    }
}
