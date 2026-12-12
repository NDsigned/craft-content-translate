<?php

namespace ndsigned\contenttranslate\tests\unit;

use ndsigned\contenttranslate\support\SlugRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SlugRuleTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'empty' => ['', 'zomerfeest', 'summer-party', true],
            'temporary draft slug' => ['__temp_abc123', 'zomerfeest', null, true],
            'still the source slug' => ['zomerfeest', 'zomerfeest', 'something-else', true],
            'made from the previous title' => ['summer-party', 'zomerfeest', 'summer-party', true],
            'written by hand' => ['beach-party-2027', 'zomerfeest', 'summer-party', false],
            'no previous title slug' => ['beach-party-2027', 'zomerfeest', '', false],
            'unknown source' => ['beach-party-2027', null, null, false],
        ];
    }

    #[DataProvider('cases')]
    public function testIsAutomatic(string $current, ?string $source, ?string $fromPrevious, bool $expected): void
    {
        $this->assertSame($expected, SlugRule::isAutomatic($current, $source, $fromPrevious));
    }
}
