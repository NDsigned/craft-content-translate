<?php

namespace craft\contentmigrations;

use Craft;
use craft\ckeditor\Field as CkeditorField;
use craft\db\Migration;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;

/**
 * Sandbox: a CKEditor field ("Article") that can hold nested entries, with Dutch content around one nested entry.
 */
class m261212_000000_ckeditor_entries extends Migration
{
    public function safeUp(): bool
    {
        $fields = Craft::$app->getFields();
        $entries = Craft::$app->getEntries();
        $blockType = $entries->getEntryTypeByHandle('textBlock');

        $article = new CkeditorField([
            'name' => 'Article', 'handle' => 'article',
            'translationMethod' => CkeditorField::TRANSLATION_METHOD_SITE,
            'toolbar' => ['heading', '|', 'bold', 'italic', 'link', 'bulletedList', '|', 'createEntry'],
        ]);
        $article->setEntryTypes([$blockType]);
        if (!$fields->saveField($article)) {
            throw new \Exception(json_encode($article->getErrors()));
        }

        $newsType = $entries->getEntryTypeByHandle('news');
        $layout = $newsType->getFieldLayout();
        $tab = $layout->getTabs()[0];
        $elements = $tab->getElements();
        // right after Body
        $pos = 0;
        foreach ($elements as $i => $el) {
            if ($el instanceof CustomField && $el->getField()->handle === 'body') {
                $pos = $i + 1;
            }
        }
        array_splice($elements, $pos, 0, [new CustomField($article)]);
        $tab->setElements($elements);
        $layout->setTabs([$tab]);
        $newsType->setFieldLayout($layout);
        if (!$entries->saveEntryType($newsType)) {
            throw new \Exception(json_encode($newsType->getErrors()));
        }

        $nlSite = Craft::$app->getSites()->getSiteByHandle('nl');
        $owner = Entry::find()->id(2)->site('nl')->one();

        $nested = new Entry([
            'typeId' => $blockType->id,
            'fieldId' => $article->id,
            'ownerId' => $owner->id,
            'siteId' => $nlSite->id,
        ]);
        $nested->setFieldValues([
            'heading' => 'Weerbericht',
            'body' => '<p>Bij <strong>harde wind</strong> verplaatsen we het feest naar het paviljoen.</p>',
        ]);
        if (!Craft::$app->getElements()->saveElement($nested)) {
            throw new \Exception(json_encode($nested->getErrors()));
        }

        $owner->setFieldValue('article', implode('', [
            '<h2>Wat je kunt verwachten</h2>',
            '<p>De avond begint met een <strong>barbecue</strong> en eindigt met een dj-set op het strand.</p>',
            sprintf('<craft-entry data-entry-id="%s">&nbsp;</craft-entry>', $nested->id),
            '<p>Vergeet je <em>zwemkleding</em> niet: we springen om middernacht in zee.</p>',
        ]));
        if (!Craft::$app->getElements()->saveElement($owner)) {
            throw new \Exception(json_encode($owner->getErrors()));
        }
        echo "    > nested entry {$nested->id}\n";
        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
