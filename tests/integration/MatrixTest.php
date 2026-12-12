<?php

namespace ndsigned\contenttranslate\tests\integration;

use Craft;
use craft\elements\Entry;

class MatrixTest extends IntegrationTestCase
{
    public function testBlocksAreTranslatedInMemoryWithTheOwner(): void
    {
        $nl = $this->createNews([], ['blocks' => $this->matrixEntries('blocks', 2)]);
        $en = $this->inSite($nl->id, $this->en);

        $jobs = $this->translator->collectJobs($en, $nl);
        $result = $this->translator->translateMany($jobs, true);

        $this->assertCount(8, $result['translated'], '4 entry fields + 2 blocks x (heading, body)');
        $blocks = array_values(array_filter($jobs, fn($j) => $j['to'] instanceof Entry && $j['to']->id !== $en->id));
        $this->assertSame('[EN-GB] Kop 1', $blocks[0]['to']->heading);
        // every block job re-renders the whole Matrix field
        $this->assertCount(1, array_unique(array_column($blocks, 'root')));
    }

    public function testCardsAreSavedIntoTheDraftAndApplyOnSave(): void
    {
        $nl = $this->createNews([], ['highlights' => $this->matrixEntries('highlights', 2)]);
        $en = $this->inSite($nl->id, $this->en);
        $liveIds = $en->highlights->ids();
        $this->assertCount(2, $liveIds);

        $draft = Craft::$app->getDrafts()->createDraft($en, Craft::$app->getUser()->getId(), provisional: true);
        $draft = $this->inSite($draft->id, $this->en, true);

        $result = $this->translator->translateMany($this->translator->collectJobs($draft, $nl), true);
        $cards = $this->translator->saveCards($result['translated']);

        $this->assertSame(2, $cards['saved']);
        $this->assertSame([], $cards['failed']);

        // live cards untouched
        foreach ($this->inSite($nl->id, $this->en)->highlights->all() as $i => $card) {
            $this->assertSame('Kop ' . ($i + 1), $card->heading);
        }
        // the draft holds translated copies that point back at the live cards
        $copies = $this->inSite($draft->id, $this->en, true)->highlights->status(null)->all();
        $this->assertCount(2, $copies);
        foreach ($copies as $i => $copy) {
            $this->assertNotContains($copy->id, $liveIds);
            $this->assertSame($liveIds[$i], $copy->getCanonicalId());
            $this->assertSame('[EN-GB] Kop ' . ($i + 1), $copy->heading);
        }

        // saving the entry (applying the draft) updates the live cards in place
        Craft::$app->getDrafts()->applyDraft($this->inSite($draft->id, $this->en, true));
        $live = $this->inSite($nl->id, $this->en)->highlights->all();
        $this->assertSame($liveIds, array_map(fn($c) => $c->id, $live));
        $this->assertSame('[EN-GB] Kop 1', $live[0]->heading);
        $this->assertSame('<p>[EN-GB] Tekst <strong>2</strong></p>', $live[1]->body->getRawContent());
        $this->assertSame('Kop 1', $this->inSite($nl->id, $this->nl)->highlights->one()->heading, 'Dutch untouched');
    }

    public function testCardsNeedADraft(): void
    {
        $nl = $this->createNews([], ['highlights' => $this->matrixEntries('highlights', 1)]);
        $en = $this->inSite($nl->id, $this->en);

        $result = $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);
        $cards = $this->translator->saveCards($result['translated']);

        $this->assertSame(0, $cards['saved']);
        $this->assertCount(1, $cards['failed']);
        $this->assertSame('Kop 1', $this->inSite($nl->id, $this->en)->highlights->one()->heading);
    }
}
