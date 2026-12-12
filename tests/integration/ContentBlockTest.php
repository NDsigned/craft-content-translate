<?php

namespace ndsigned\contenttranslate\tests\integration;

class ContentBlockTest extends IntegrationTestCase
{
    public function testContentBlockFieldsAreTranslatedWithTheOwner(): void
    {
        $nl = $this->createNews([], ['hero' => ['fields' => ['heading' => 'Het feest van het jaar', 'tagline' => 'Muziek aan zee.']]]);
        $en = $this->inSite($nl->id, $this->en);

        $jobs = $this->translator->collectJobs($en, $nl);
        $result = $this->translator->translateMany($jobs, true);

        $this->assertCount(6, $result['translated'], '4 entry fields + hero heading and tagline');
        $this->assertSame('[EN-GB] Het feest van het jaar', $en->hero->heading);
        $this->assertSame('[EN-GB] Muziek aan zee.', $en->hero->tagline);
        // Both hero jobs re-render the hero field itself
        $heroJobs = array_values(array_filter($jobs, fn($j) => $j['to'] !== $en));
        $this->assertCount(1, array_unique(array_column($heroJobs, 'root')));

        $this->assertSame('Het feest van het jaar', $this->inSite($nl->id, $this->en)->hero->heading, 'nothing is saved');
    }

    public function testTranslatedContentBlockIsLeftAlone(): void
    {
        $nl = $this->createNews([], ['hero' => ['fields' => ['heading' => 'Het feest van het jaar', 'tagline' => 'Muziek aan zee.']]]);
        $en = $this->inSite($nl->id, $this->en);
        $en->hero->setFieldValue('heading', 'Party of the year');

        $result = $this->translator->translateMany($this->translator->collectJobs($en, $nl), true);

        $this->assertCount(1, $result['skipped']);
        $this->assertSame('Party of the year', $en->hero->heading);
    }
}
