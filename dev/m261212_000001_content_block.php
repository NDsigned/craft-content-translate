<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fields\ContentBlock;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;

/**
 * Sandbox: a Content Block field ("Hero") with a heading and a tagline (reused text fields), filled in Dutch.
 */
class m261212_000001_content_block extends Migration
{
    public function safeUp(): bool
    {
        $fields = Craft::$app->getFields();
        $entries = Craft::$app->getEntries();

        $hero = new ContentBlock(['name' => 'Hero', 'handle' => 'hero']);
        $layout = new FieldLayout(['type' => \craft\elements\ContentBlock::class]);
        $tab = new FieldLayoutTab(['name' => 'Content', 'layout' => $layout]);
        $tab->setElements([
            new CustomField($fields->getFieldByHandle('time'), ['handle' => 'heading', 'label' => 'Heading']),
            new CustomField($fields->getFieldByHandle('summary'), ['handle' => 'tagline', 'label' => 'Tagline']),
        ]);
        $layout->setTabs([$tab]);
        $hero->setFieldLayout($layout);
        if (!$fields->saveField($hero)) {
            throw new \Exception(json_encode($hero->getErrors()));
        }

        $newsType = $entries->getEntryTypeByHandle('news');
        $newsLayout = $newsType->getFieldLayout();
        $newsTab = $newsLayout->getTabs()[0];
        $elements = $newsTab->getElements();
        array_splice($elements, 1, 0, [new CustomField($hero)]);
        $newsTab->setElements($elements);
        $newsLayout->setTabs([$newsTab]);
        $newsType->setFieldLayout($newsLayout);
        if (!$entries->saveEntryType($newsType)) {
            throw new \Exception(json_encode($newsType->getErrors()));
        }

        $e = Entry::find()->id(2)->site('nl')->one();
        $e->setFieldValue('hero', ['fields' => ['heading' => 'Het feest van het jaar', 'tagline' => 'Muziek, eten en vuurwerk aan zee.']]);
        if (!Craft::$app->getElements()->saveElement($e)) {
            throw new \Exception(json_encode($e->getErrors()));
        }
        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
