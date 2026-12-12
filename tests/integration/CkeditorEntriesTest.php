<?php

namespace ndsigned\contenttranslate\tests\integration;

use Craft;
use craft\elements\Entry;

class CkeditorEntriesTest extends IntegrationTestCase
{
    private function newsWithArticle(): Entry
    {
        $nl = $this->createNews();
        $nested = new Entry([
            'typeId' => $this->textBlockType(),
            'fieldId' => Craft::$app->getFields()->getFieldByHandle('article')->id,
            'ownerId' => $nl->id,
            'siteId' => $this->nl->id,
        ]);
        $nested->setFieldValues(['heading' => 'Weerbericht', 'body' => '<p>Bij <strong>harde wind</strong> naar binnen.</p>']);
        $this->save($nested);

        $nl->setFieldValue('article', "<p>Voor</p><craft-entry data-entry-id=\"{$nested->id}\">&nbsp;</craft-entry><p>Na</p>");
        $this->save($nl);
        return $nl;
    }

    public function testTextAndNestedEntryAreTranslated(): void
    {
        $nl = $this->newsWithArticle();
        $nlNestedId = $nl->article->getChunks(false)->first(fn($c) => $c instanceof \craft\ckeditor\data\Entry)->entryId;
        $en = $this->inSite($nl->id, $this->en);

        $result = $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);
        $this->assertSame([], $result['failed']);

        $html = $en->article->getRawContent();
        $this->assertMatchesRegularExpression('#^<p>\[EN-GB\] Voor</p><craft-entry data-entry-id="(\d+)"[^>]*>.*</craft-entry><p>Na</p>$#s', $html);
        preg_match('/data-entry-id="(\d+)"/', $html, $m);
        $copyId = (int)$m[1];
        $this->assertNotSame($nlNestedId, $copyId, 'the English text points at its own copy');

        $copy = $this->inSite($copyId, $this->en);
        $this->assertNotNull($copy, 'the copy lives in the English site');
        $this->assertSame('[EN-GB] Weerbericht', $copy->heading);
        $this->assertSame('<p>[EN-GB] Bij <strong>harde wind</strong> naar binnen.</p>', $copy->body->getRawContent());

        $source = $this->inSite($nlNestedId, $this->nl);
        $this->assertSame('Weerbericht', $source->heading, 'the Dutch entry is untouched');
    }

    public function testTranslatedArticleIsSkippedNextTime(): void
    {
        $nl = $this->newsWithArticle();
        $en = $this->inSite($nl->id, $this->en);
        $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);
        $this->save($en);

        $en = $this->inSite($nl->id, $this->en);
        $result = $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);
        $this->assertSame([], $result['translated']);
    }

    public function testSavedTranslationKeepsOneEnglishEntry(): void
    {
        $nl = $this->newsWithArticle();
        $en = $this->inSite($nl->id, $this->en);
        $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);
        $this->save($en);

        // translate again over the top, save: the first copy is cleaned up by Craft
        $en = $this->inSite($nl->id, $this->en);
        $this->translator->translateMany($this->translator->collectJobs($en, $nl), false);
        $this->save($en);

        $fieldId = Craft::$app->getFields()->getFieldByHandle('article')->id;
        $owned = Entry::find()->ownerId($nl->id)->fieldId($fieldId)->siteId($this->en->id)->status(null)->ids();
        $this->assertCount(1, $owned);
    }
}
