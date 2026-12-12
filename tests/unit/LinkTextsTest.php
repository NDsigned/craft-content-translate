<?php

namespace ndsigned\contenttranslate\tests\unit;

use ndsigned\contenttranslate\support\LinkTexts;
use PHPUnit\Framework\TestCase;

class LinkTextsTest extends TestCase
{
    public function testRoundTripKeepsEachPartAndSpecialCharacters(): void
    {
        $packed = LinkTexts::pack(['label' => 'Fish & chips <now>', 'title' => '“Quoted” title', 'ariaLabel' => 'Open']);

        $this->assertSame(['label' => 'Fish & chips <now>', 'title' => '“Quoted” title', 'ariaLabel' => 'Open'], LinkTexts::unpack($packed));
    }

    public function testEmptyPartsAreLeftOut(): void
    {
        $packed = LinkTexts::pack(['label' => 'Lees meer', 'title' => '', 'ariaLabel' => null]);

        $this->assertSame('<p data-ct-part="label">Lees meer</p>', $packed);
        $this->assertSame('', LinkTexts::pack(['label' => '  ']));
    }

    public function testUnpackIgnoresUnknownPartsAndStrayMarkup(): void
    {
        $out = LinkTexts::unpack('<p data-ct-part="label"><b>Read</b> more</p><p data-ct-part="class">x</p>');

        $this->assertSame(['label' => 'Read more'], $out);
    }
}
