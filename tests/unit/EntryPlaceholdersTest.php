<?php

namespace quicktranslate\tests\unit;

use PHPUnit\Framework\TestCase;
use quicktranslate\support\EntryPlaceholders;

class EntryPlaceholdersTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $html = '<p>Before</p>' . EntryPlaceholders::placeholder(0) . '<p>Middle</p>' . EntryPlaceholders::placeholder(1);
        $this->assertSame(
            '<p>Before</p><craft-entry data-entry-id="86">&nbsp;</craft-entry><p>Middle</p><craft-entry data-entry-id="87">&nbsp;</craft-entry>',
            EntryPlaceholders::restore($html, [0 => 86, 1 => 87]),
        );
    }

    public function testPlaceholderWithoutEntryIsDropped(): void
    {
        $html = '<p>A</p>' . EntryPlaceholders::placeholder(0) . '<p>B</p>';
        $this->assertSame('<p>A</p><p>B</p>', EntryPlaceholders::restore($html, []));
    }

    public function testToleratesTranslatorWhitespaceAndCase(): void
    {
        $this->assertSame(
            '<craft-entry data-entry-id="5">&nbsp;</craft-entry>',
            EntryPlaceholders::restore('<QT-ENTRY  i="0" > </QT-ENTRY>', [0 => 5]),
        );
    }

    public function testUnwrapsPlaceholderWrappedInParagraph(): void
    {
        $this->assertSame(
            '<p>Text</p><craft-entry data-entry-id="5">&nbsp;</craft-entry>',
            EntryPlaceholders::restore('<p>Text</p><p> <qt-entry i="0"></qt-entry> </p>', [0 => 5]),
        );
    }

    public function testLeavesInlinePlaceholderInsideTextAlone(): void
    {
        $this->assertSame(
            '<p>See <craft-entry data-entry-id="5">&nbsp;</craft-entry> here</p>',
            EntryPlaceholders::restore('<p>See <qt-entry i="0"></qt-entry> here</p>', [0 => 5]),
        );
    }
}
