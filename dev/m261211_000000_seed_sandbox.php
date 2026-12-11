<?php

namespace craft\contentmigrations;

use Craft;
use craft\base\Field;
use craft\ckeditor\Field as CkeField;
use craft\db\Migration;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\fields\Matrix;
use craft\fields\PlainText;
use craft\models\EntryType;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use craft\models\Section;
use craft\models\Section_SiteSettings;
use craft\models\Site;

/**
 * Sandbox seed: English site, a News section with text, CKEditor and Matrix fields, one Dutch entry.
 */
class m261211_000000_seed_sandbox extends Migration
{
    public function safeUp(): bool
    {
        $sites = Craft::$app->getSites();
        $nl = $sites->getPrimarySite();
        $nl->name = 'Nederlands';
        $nl->handle = 'nl';
        $sites->saveSite($nl);

        $en = $sites->getSiteByHandle('en');
        if (!$en) {
            $en = new Site([
                'groupId' => $nl->groupId,
                'name' => 'English',
                'handle' => 'en',
                'language' => 'en-GB',
                'hasUrls' => true,
                'baseUrl' => '$PRIMARY_SITE_URL/en',
                'enabled' => true,
            ]);
            if (!$sites->saveSite($en)) {
                throw new \Exception('EN site: ' . json_encode($en->getErrors()));
            }
        }

        $fields = Craft::$app->getFields();
        $make = function (Field $f) use ($fields): Field {
            if (!$fields->saveField($f)) {
                throw new \Exception($f->handle . ': ' . json_encode($f->getErrors()));
            }
            return $f;
        };

        $summary = $make(new PlainText([
            'name' => 'Summary', 'handle' => 'summary', 'multiline' => true,
            'translationMethod' => Field::TRANSLATION_METHOD_SITE,
        ]));
        $time = $make(new PlainText([
            'name' => 'Time', 'handle' => 'time',
            'translationMethod' => Field::TRANSLATION_METHOD_SITE,
        ]));
        $body = $make(new CkeField([
            'name' => 'Body', 'handle' => 'body',
            'translationMethod' => Field::TRANSLATION_METHOD_SITE,
        ]));
        $internal = $make(new PlainText([
            'name' => 'Internal note', 'handle' => 'internalNote',
            'translationMethod' => Field::TRANSLATION_METHOD_NONE,
        ]));

        $entryTypes = Craft::$app->getEntries();

        // Nested entry type for Matrix
        $blockType = new EntryType(['name' => 'Text block', 'handle' => 'textBlock', 'hasTitleField' => false]);
        $blockLayout = new FieldLayout(['type' => Entry::class]);
        $blockLayout->setTabs([new FieldLayoutTab(['name' => 'Content', 'layout' => $blockLayout, 'elements' => [
            new CustomField($fields->getFieldByHandle('summary'), ['handle' => 'heading', 'label' => 'Heading']),
            new CustomField($body),
        ]])]);
        $blockType->setFieldLayout($blockLayout);
        if (!$entryTypes->saveEntryType($blockType)) {
            throw new \Exception('blockType: ' . json_encode($blockType->getErrors()));
        }

        $blocks = new Matrix([
            'name' => 'Blocks', 'handle' => 'blocks',
            'viewMode' => Matrix::VIEW_MODE_BLOCKS,
            'propagationMethod' => \craft\enums\PropagationMethod::All,
        ]);
        $blocks->setEntryTypes([$blockType]);
        $make($blocks);

        $newsType = new EntryType(['name' => 'News', 'handle' => 'news']);
        $layout = new FieldLayout(['type' => Entry::class]);
        $layout->setTabs([new FieldLayoutTab(['name' => 'Content', 'layout' => $layout, 'elements' => [
            new EntryTitleField(),
            new CustomField($time),
            new CustomField($summary),
            new CustomField($body),
            new CustomField($blocks),
            new CustomField($internal),
        ]])]);
        $newsType->setFieldLayout($layout);
        if (!$entryTypes->saveEntryType($newsType)) {
            throw new \Exception('newsType: ' . json_encode($newsType->getErrors()));
        }

        $section = new Section([
            'name' => 'News', 'handle' => 'news', 'type' => Section::TYPE_CHANNEL,
            'propagationMethod' => \craft\enums\PropagationMethod::All,
        ]);
        $section->setEntryTypes([$newsType]);
        $siteSettings = [];
        foreach ([$nl, $en] as $site) {
            $siteSettings[$site->id] = new Section_SiteSettings([
                'siteId' => $site->id, 'enabledByDefault' => true, 'hasUrls' => true,
                'uriFormat' => 'news/{slug}', 'template' => '',
            ]);
        }
        $section->setSiteSettings($siteSettings);
        if (!$entryTypes->saveSection($section)) {
            throw new \Exception('section: ' . json_encode($section->getErrors()));
        }

        $entry = new Entry([
            'sectionId' => $section->id,
            'typeId' => $newsType->id,
            'siteId' => $nl->id,
            'title' => 'Zomerfeest op het strand',
        ]);
        $entry->setFieldValues([
            'time' => 'diner 18:00 · muziek vanaf 22:00',
            'summary' => 'Een avond vol muziek, eten en kitesurfen voor de hele familie.',
            'body' => '<p>Kom naar het <strong>zomerfeest</strong> op het strand van Wijk aan Zee. Neem je eigen kite mee!</p><ul><li>Gratis parkeren</li><li>Kinderen gratis toegang</li></ul>',
            'internalNote' => 'Do not translate me',
        ]);
        if (!Craft::$app->getElements()->saveElement($entry)) {
            throw new \Exception('entry: ' . json_encode($entry->getErrors()));
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
