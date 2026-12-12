<?php

namespace ndsigned\contenttranslate\tests\integration;

use Craft;
use ndsigned\contenttranslate\Plugin;

class TranslateFieldsTest extends IntegrationTestCase
{
    public function testTranslateAllFillsTranslatableFieldsOnly(): void
    {
        $nl = $this->createNews();
        $en = $this->inSite($nl->id, $this->en);

        $result = $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);

        $this->assertCount(4, $result['translated'], 'title, time, summary, body');
        $this->assertSame([], $result['failed']);
        $this->assertSame('[EN-GB] Zomerfeest op het strand', $en->title);
        $this->assertSame('[EN-GB] diner 18:00', $en->time);
        $this->assertSame('[EN-GB] Een avond vol muziek.', $en->summary);
        $this->assertSame('<p>[EN-GB] Kom naar het <strong>zomerfeest</strong>.</p>', $en->body->getRawContent());
        $this->assertSame('Niet vertalen', $en->internalNote, 'fields shared by all sites are never touched');
    }

    public function testNothingIsSaved(): void
    {
        $nl = $this->createNews();
        $en = $this->inSite($nl->id, $this->en);
        $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);

        $this->assertSame('Zomerfeest op het strand', $this->inSite($nl->id, $this->en)->title);
    }

    public function testTranslateAllLeavesTranslatedFieldsAlone(): void
    {
        $nl = $this->createNews();
        $en = $this->inSite($nl->id, $this->en);
        $en->time = 'dinner at 6 pm';

        $result = $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);

        $this->assertCount(3, $result['translated']);
        $this->assertCount(1, $result['skipped']);
        $this->assertSame('dinner at 6 pm', $en->time);
    }

    public function testLeftoversInTheSourceLanguageAreTranslated(): void
    {
        $nl = $this->createNews();
        $en = $this->inSite($nl->id, $this->en);
        // Differs from the Dutch source but is still Dutch (the test translator detects its own "[NL]" marker)
        $en->time = '[NL] diner om 18:00';
        // Differs and is English: left alone
        $en->summary = '[EN] An evening of music.';

        $result = $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);

        $this->assertCount(3, $result['translated'], 'title, body and the Dutch leftover in time');
        $this->assertCount(1, $result['skipped']);
        $this->assertSame('[EN-GB] diner 18:00', $en->time);
        $this->assertSame('[EN] An evening of music.', $en->summary);
    }

    public function testExcludedFieldsAreNeverTranslated(): void
    {
        Plugin::getInstance()->getSettings()->excludedFields = [Craft::$app->getFields()->getFieldByHandle('time')->uid];
        $nl = $this->createNews();
        $en = $this->inSite($nl->id, $this->en);

        $result = $this->translator->translateMany($this->translator->collectJobs($en, $nl), false);

        $this->assertCount(3, $result['translated'], 'title, summary, body');
        $this->assertSame('diner 18:00', $en->time);
        $layoutElement = array_values(array_filter($en->getFieldLayout()->getCustomFieldElements(), fn($el) => $el->attribute() === 'time'))[0];
        $this->assertFalse($this->translator->supports($layoutElement), 'no globe or menu item either');
    }

    public function testOverwriteTranslatesEverything(): void
    {
        $nl = $this->createNews();
        $en = $this->inSite($nl->id, $this->en);
        $en->time = 'dinner at 6 pm';

        $result = $this->translator->translateMany($this->translator->collectJobs($en, $nl), false);

        $this->assertCount(4, $result['translated']);
        $this->assertSame('[EN-GB] diner 18:00', $en->time);
    }

    public function testEmptySourceFieldsAreSkipped(): void
    {
        $nl = $this->createNews([], ['summary' => '']);
        $en = $this->inSite($nl->id, $this->en);

        $result = $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);

        $this->assertCount(3, $result['translated']);
    }

    public function testSlugFollowsTranslatedTitleUnlessWrittenByHand(): void
    {
        $nl = $this->createNews();
        $en = $this->inSite($nl->id, $this->en);
        $previous = $en->title;
        $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);

        $this->assertSame('en-gb-zomerfeest-op-het-strand', $this->translator->syncSlug($en, $nl, $previous));
        $this->assertSame('en-gb-zomerfeest-op-het-strand', $en->slug);

        $en2 = $this->inSite($nl->id, $this->en);
        $en2->slug = 'beach-party-2027';
        $previous = $en2->title;
        $this->translator->translateMany($this->translator->collectJobs($en2, $nl), true);
        $this->assertNull($this->translator->syncSlug($en2, $nl, $previous));
        $this->assertSame('beach-party-2027', $en2->slug);
    }

    public function testLanguageOverrideChangesTarget(): void
    {
        \ndsigned\contenttranslate\Plugin::getInstance()->getSettings()->languageOverrides = ['en' => 'EN-US'];
        $nl = $this->createNews();
        $en = $this->inSite($nl->id, $this->en);

        $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);

        $this->assertSame('[EN-US] Zomerfeest op het strand', $en->title);
    }
}
