<?php

namespace ndsigned\contenttranslate\tests\unit;

use ndsigned\contenttranslate\support\SiteRefs;
use PHPUnit\Framework\TestCase;

class SiteRefsTest extends TestCase
{
    private function lookup(array $known): callable
    {
        return fn(string $handle, int $id) => array_key_exists("$handle:$id", $known) ? $known["$handle:$id"] : false;
    }

    public function testLinkToTheSourceSiteMovesToTheTargetSite(): void
    {
        $html = '<p>Lees <a href="{entry:12@1:url||https://example.com/nl/programma}">het programma</a>.</p>';

        $out = SiteRefs::retarget($html, 1, 2, $this->lookup(['entry:12' => 'https://example.com/en/programme']));

        $this->assertSame('<p>Lees <a href="{entry:12@2:url||https://example.com/en/programme}">het programma</a>.</p>', $out);
    }

    public function testTagsWithoutFallbackAndOtherElementTypes(): void
    {
        $out = SiteRefs::retarget('{entry:12@1:url} {asset:7@1:url}', 1, 2, $this->lookup(['entry:12' => 'x', 'asset:7' => null]));

        $this->assertSame('{entry:12@2:url} {asset:7@2:url}', $out);
    }

    public function testElementMissingOnTargetSiteIsLeftAlone(): void
    {
        $html = '<a href="{entry:12@1:url||https://example.com/nl/x}">x</a>';

        $this->assertSame($html, SiteRefs::retarget($html, 1, 2, $this->lookup([])));
    }

    public function testLinksToOtherSitesAndWithoutSiteAreLeftAlone(): void
    {
        $html = '<a href="{entry:12@3:url||a}">a</a> <a href="{entry:12:url||b}">b</a>';

        $this->assertSame($html, SiteRefs::retarget($html, 1, 2, $this->lookup(['entry:12' => 'https://example.com/en'])));
    }

    public function testKeepsOldFallbackWhenTargetHasNoUrlAndEscapesNewOnes(): void
    {
        $out = SiteRefs::retarget('{entry:12@1:url||old} {entry:13@1:url||old}', 1, 2, $this->lookup([
            'entry:12' => null,
            'entry:13' => 'https://example.com/en?a=1&b="2"',
        ]));

        $this->assertSame('{entry:12@2:url||old} {entry:13@2:url||https://example.com/en?a=1&amp;b=&quot;2&quot;}', $out);
    }

    public function testSameSiteChangesNothing(): void
    {
        $this->assertSame('{entry:12@1:url}', SiteRefs::retarget('{entry:12@1:url}', 1, 1, fn() => 'x'));
    }
}
