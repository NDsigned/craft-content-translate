<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fields\Link;

/**
 * Sandbox: a translatable Link field ("Button") with a label and title text, linking to the entry itself, plus a
 * link to that entry inside the Dutch Body text.
 */
class m261212_000002_link_field extends Migration
{
    public function safeUp(): bool
    {
        $fields = Craft::$app->getFields();
        $entries = Craft::$app->getEntries();

        $button = new Link([
            'name' => 'Button',
            'handle' => 'button',
            'types' => ['entry', 'url'],
            'showLabelField' => true,
            'advancedFields' => ['title', 'target'],
            'translationMethod' => Link::TRANSLATION_METHOD_SITE,
        ]);
        if (!$fields->saveField($button)) {
            throw new \Exception(json_encode($button->getErrors()));
        }

        $newsType = $entries->getEntryTypeByHandle('news');
        $layout = $newsType->getFieldLayout();
        $tab = $layout->getTabs()[0];
        $elements = $tab->getElements();
        $elements[] = new CustomField($button);
        $tab->setElements($elements);
        $layout->setTabs([$tab]);
        $newsType->setFieldLayout($layout);
        if (!$entries->saveEntryType($newsType)) {
            throw new \Exception(json_encode($newsType->getErrors()));
        }

        $e = Entry::find()->id(2)->site('nl')->one();
        $url = $e->getUrl();
        $e->setFieldValue('button', [
            'type' => 'entry',
            'value' => '{entry:2@1:url}',
            'label' => 'Bekijk het programma',
            'title' => 'Alles over het zomerfeest',
        ]);
        $body = (string)$e->getFieldValue('body')?->getRawContent();
        $e->setFieldValue('body', $body . '<p>Lees ook <a href="{entry:2@1:url||' . $url . '}">het volledige programma</a>.</p>');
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
