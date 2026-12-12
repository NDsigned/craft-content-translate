<?php

namespace ndsigned\contenttranslate\tests\integration;

use Craft;
use craft\base\ElementInterface;
use craft\elements\Entry;
use craft\elements\User;
use craft\models\Site;
use ndsigned\contenttranslate\Plugin;
use ndsigned\contenttranslate\services\FieldTranslator;
use PHPUnit\Framework\TestCase;

/**
 * Runs against the sandbox content model (dev/ seed migrations): sites "nl" (primary) and "en" (en-GB),
 * a "news" section with title, time, summary, body, article (CKEditor with entries), blocks (Matrix blocks view),
 * highlights (Matrix cards view) and internalNote (not translatable).
 *
 * Translations use the test translator (no API key), which prefixes text with "[EN-GB] ".
 * Every entry a test creates is hard-deleted afterwards.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected FieldTranslator $translator;
    protected Site $nl;
    protected Site $en;

    /** @var ElementInterface[] */
    private array $created = [];
    private array $originalSettings = [];

    protected function setUp(): void
    {
        parent::setUp();
        $plugin = Plugin::getInstance();
        $this->assertNotNull($plugin, 'The plugin is not installed in this Craft project.');

        $settings = $plugin->getSettings();
        $this->originalSettings = ['apiKey' => $settings->apiKey, 'languageOverrides' => $settings->languageOverrides, 'excludedFields' => $settings->excludedFields];
        $settings->apiKey = '';
        $settings->languageOverrides = [];
        $settings->excludedFields = [];

        $this->translator = $plugin->fieldTranslator;
        $this->nl = Craft::$app->getSites()->getSiteByHandle('nl');
        $this->en = Craft::$app->getSites()->getSiteByHandle('en');
        $this->assertNotNull($this->nl, 'Site "nl" missing: apply the dev/ seed migrations.');
        $this->assertNotNull($this->en, 'Site "en" missing: apply the dev/ seed migrations.');

        if (!Craft::$app->getUser()->getIdentity()) {
            Craft::$app->getUser()->setIdentity(User::find()->admin()->one());
        }
    }

    protected function tearDown(): void
    {
        $elements = Craft::$app->getElements();
        foreach (array_reverse($this->created) as $element) {
            foreach (Entry::find()->draftOf($element->id)->drafts(true)->provisionalDrafts(null)->site('*')->status(null)->unique()->all() as $draft) {
                $elements->deleteElement($draft, true);
            }
            $fresh = Entry::find()->id($element->id)->site('*')->status(null)->unique()->one();
            if ($fresh) {
                $elements->deleteElement($fresh, true);
            }
        }
        $this->created = [];

        $settings = Plugin::getInstance()->getSettings();
        $settings->apiKey = $this->originalSettings['apiKey'];
        $settings->languageOverrides = $this->originalSettings['languageOverrides'];
        $settings->excludedFields = $this->originalSettings['excludedFields'];
        parent::tearDown();
    }

    /**
     * Creates a news entry in the Dutch site (propagated to English, which starts with the same per-site values).
     */
    protected function createNews(array $attributes = [], array $fields = []): Entry
    {
        $section = Craft::$app->getEntries()->getSectionByHandle('news');
        $entry = new Entry([
            'sectionId' => $section->id,
            'typeId' => Craft::$app->getEntries()->getEntryTypeByHandle('news')->id,
            'siteId' => $this->nl->id,
            'title' => 'Zomerfeest op het strand',
        ] + $attributes);
        $entry->setFieldValues($fields + [
            'time' => 'diner 18:00',
            'summary' => 'Een avond vol muziek.',
            'body' => '<p>Kom naar het <strong>zomerfeest</strong>.</p>',
            'internalNote' => 'Niet vertalen',
        ]);
        $this->save($entry);
        $this->created[] = $entry;
        return $entry;
    }

    protected function save(ElementInterface $element): void
    {
        $this->assertTrue(Craft::$app->getElements()->saveElement($element), 'Save failed: ' . json_encode($element->getErrors()));
    }

    protected function inSite(int $id, Site $site, bool $drafts = false): ?Entry
    {
        $query = Entry::find()->id($id)->siteId($site->id)->status(null);
        if ($drafts) {
            $query->drafts(null)->provisionalDrafts(null);
        }
        return $query->one();
    }

    protected function textBlockType(): int
    {
        return Craft::$app->getEntries()->getEntryTypeByHandle('textBlock')->id;
    }

    protected function matrixEntries(string $handle, int $count): array
    {
        $entries = [];
        for ($i = 1; $i <= $count; $i++) {
            $entries["new$i"] = ['type' => 'textBlock', 'enabled' => true, 'fields' => [
                'heading' => "Kop $i",
                'body' => "<p>Tekst <strong>$i</strong></p>",
            ]];
        }
        return ['entries' => $entries, 'sortOrder' => array_keys($entries)];
    }
}
