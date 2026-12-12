<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use craft\elements\Entry;
use craft\enums\PropagationMethod;
use craft\fieldlayoutelements\CustomField;
use craft\fields\Matrix;

/**
 * Sandbox: a second Matrix field ("Highlights") in cards view, with two Dutch nested entries.
 */
class m261211_000001_cards_matrix extends Migration
{
    public function safeUp(): bool
    {
        $fields = Craft::$app->getFields();
        $entries = Craft::$app->getEntries();
        $blockType = $entries->getEntryTypeByHandle('textBlock');

        $cards = new Matrix([
            'name' => 'Highlights', 'handle' => 'highlights',
            'viewMode' => Matrix::VIEW_MODE_CARDS,
            'propagationMethod' => PropagationMethod::All,
        ]);
        $cards->setEntryTypes([$blockType]);
        if (!$fields->saveField($cards)) {
            throw new \Exception(json_encode($cards->getErrors()));
        }

        $newsType = $entries->getEntryTypeByHandle('news');
        $layout = $newsType->getFieldLayout();
        $tab = $layout->getTabs()[0];
        $elements = $tab->getElements();
        array_splice($elements, 5, 0, [new CustomField($cards)]);
        $tab->setElements($elements);
        $layout->setTabs([$tab]);
        $newsType->setFieldLayout($layout);
        if (!$entries->saveEntryType($newsType)) {
            throw new \Exception(json_encode($newsType->getErrors()));
        }

        $e = Entry::find()->id(2)->site('nl')->one();
        $e->setFieldValue('highlights', [
            'entries' => [
                'new1' => ['type' => 'textBlock', 'enabled' => true, 'fields' => ['heading' => 'Vuurwerk om middernacht', 'body' => '<p>Het <strong>vuurwerk</strong> begint om 00:00 boven zee.</p>']],
                'new2' => ['type' => 'textBlock', 'enabled' => true, 'fields' => ['heading' => 'Foodtrucks', 'body' => '<p>Er staan zes foodtrucks met vegetarische opties.</p>']],
            ],
            'sortOrder' => ['new1', 'new2'],
        ]);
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
