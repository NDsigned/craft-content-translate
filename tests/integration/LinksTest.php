<?php

namespace ndsigned\contenttranslate\tests\integration;

use craft\elements\Entry;

/**
 * Link field texts, and links to other pages: after translating they point at the target site's version of the page.
 */
class LinksTest extends IntegrationTestCase
{
    private function buttonValue(Entry $entry): array
    {
        return (array)$entry->getFieldLayout()->getFieldByHandle('button')->serializeValue($entry->getFieldValue('button'), $entry);
    }

    private function jobsFor(Entry $to, Entry $from, string $handle): array
    {
        return array_values(array_filter($this->translator->collectJobs($to, $from), fn($j) => $j['el']->attribute() === $handle));
    }

    public function testLinkLabelIsTranslatedAndTheLinkStays(): void
    {
        $page = $this->createNews(['title' => 'Programma']);
        $nl = $this->createNews([], ['button' => ['type' => 'entry', 'value' => "{entry:$page->id@{$this->nl->id}:url}", 'label' => 'Bekijk het programma']]);
        $en = $this->inSite($nl->id, $this->en);

        $result = $this->translator->translateMany($this->jobsFor($en, $nl, 'button'), false);

        $this->assertCount(1, $result['translated']);
        $value = $this->buttonValue($en);
        $this->assertSame('[EN-GB] Bekijk het programma', $value['label']);
        $this->assertSame("{entry:$page->id@{$this->en->id}:url}", $value['value'], 'Craft already pointed the new English link at the English page');
    }

    public function testEmptyLinkIsCopiedFromTheSourceAndPointsAtTheTargetSite(): void
    {
        $page = $this->createNews(['title' => 'Programma']);
        $nl = $this->createNews([], ['button' => ['type' => 'entry', 'value' => "{entry:$page->id@{$this->nl->id}:url}", 'label' => 'Bekijk het programma']]);
        $en = $this->inSite($nl->id, $this->en);
        $en->setFieldValue('button', null);
        $this->save($en);
        $en = $this->inSite($nl->id, $this->en);

        $this->translator->translateMany($this->jobsFor($en, $nl, 'button'), false);

        $value = $this->buttonValue($en);
        $this->assertSame("{entry:$page->id@{$this->en->id}:url}", $value['value']);
        $this->assertSame('[EN-GB] Bekijk het programma', $value['label']);
    }

    public function testLinksInTextPointAtTheTargetSite(): void
    {
        $page = $this->createNews(['title' => 'Programma']);
        $nlUrl = $this->inSite($page->id, $this->nl)->getUrl();
        $enUrl = $this->inSite($page->id, $this->en)->getUrl();
        $nl = $this->createNews([], ['body' => "<p>Lees <a href=\"{entry:$page->id@{$this->nl->id}:url||$nlUrl}\">het programma</a>.</p>"]);
        $en = $this->inSite($nl->id, $this->en);

        $this->translator->translateMany($this->jobsFor($en, $nl, 'body'), false);

        $raw = $en->getFieldValue('body')->getRawContent();
        $this->assertStringContainsString("{entry:$page->id@{$this->en->id}:url||$enUrl}", $raw);
        $this->assertStringNotContainsString("@{$this->nl->id}:url", $raw);
    }
}
