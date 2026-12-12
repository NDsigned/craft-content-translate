<?php

namespace ndsigned\contenttranslate\services;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\ckeditor\data\Entry as EntryChunk;
use craft\ckeditor\Field as CkeditorField;
use craft\db\Table;
use craft\elements\db\EntryQuery;
use craft\elements\Entry;
use craft\fieldlayoutelements\BaseField;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\fieldlayoutelements\TitleField;
use craft\fields\ContentBlock as ContentBlockField;
use craft\fields\data\LinkData;
use craft\fields\Link as LinkField;
use craft\fields\Matrix;
use craft\fields\PlainText;
use craft\helpers\Db;
use craft\helpers\ElementHelper;
use craft\models\FieldLayout;
use ndsigned\contenttranslate\Plugin;
use ndsigned\contenttranslate\providers\DeepLProvider;
use ndsigned\contenttranslate\providers\FakeProvider;
use ndsigned\contenttranslate\providers\ProviderInterface;
use ndsigned\contenttranslate\support\EntryPlaceholders;
use ndsigned\contenttranslate\support\LinkTexts;
use ndsigned\contenttranslate\support\Msg;
use ndsigned\contenttranslate\support\SiteRefs;
use ndsigned\contenttranslate\support\SlugRule;
use yii\base\Component;
use yii\base\UserException;

/**
 * Reads a field's value on the source-site element, translates it, and sets it on the target element (in memory).
 *
 * Proof of concept: title, Plain Text, CKEditor (without nested entries) and Matrix in blocks view (recursive).
 * The real plugin gets one adapter
 * per field type, registered through an event.
 */
class FieldTranslator extends Component
{
    public function supports(BaseField $layoutElement): bool
    {
        if ($layoutElement instanceof TitleField) {
            return true;
        }
        if (!$layoutElement instanceof CustomField) {
            return false;
        }
        try {
            $field = $layoutElement->getField();
        } catch (\Throwable) {
            return false;
        }
        if (Plugin::getInstance()->getSettings()->isExcluded($layoutElement->uid)) {
            return false;
        }
        return $this->isTextField($field);
    }

    /**
     * Field types with text to translate. A Link field counts when it shows text editors can change: its label,
     * title text or ARIA label.
     */
    public function isTextField(mixed $field): bool
    {
        if ($field instanceof PlainText || $field instanceof CkeditorField) {
            return true;
        }
        return $field instanceof LinkField
            && ($field->showLabelField || array_intersect(['title', 'ariaLabel'], $field->advancedFields));
    }

    /**
     * Text fields an admin can mark as "don't translate", per place they're used: one Craft field can appear in many
     * entry types under different names (a "Ship name" here, a "Headline" there), so each placement counts.
     *
     * @return list<array{group: string, fields: list<array{uid: string, label: string, handle: string}>}>
     */
    public function excludableFields(): array
    {
        $groups = [];
        $add = function(string $group, ?FieldLayout $layout) use (&$groups): void {
            $fields = [];
            foreach ($layout?->getCustomFieldElements() ?? [] as $el) {
                try {
                    $field = $el->getField();
                } catch (\Throwable) {
                    continue;
                }
                if ($this->isTextField($field) && $field->translationMethod !== Field::TRANSLATION_METHOD_NONE) {
                    $fields[] = ['uid' => $el->uid, 'label' => (string)($el->label() ?? $field->name), 'handle' => $el->attribute()];
                }
            }
            if ($fields) {
                $groups[] = ['group' => $group, 'fields' => $fields];
            }
        };
        foreach (Craft::$app->getEntries()->getAllEntryTypes() as $entryType) {
            $add((string)$entryType->name, $entryType->getFieldLayout());
        }
        foreach (Craft::$app->getFields()->getAllFields() as $field) {
            if ($field instanceof ContentBlockField) {
                $add((string)$field->name, $field->getFieldLayout());
            }
        }
        usort($groups, fn($a, $b) => strcasecmp($a['group'], $b['group']));
        return $groups;
    }

    /**
     * Public stand-in for BaseField::translatable(), which is protected.
     * A field whose value is shared by all sites must never be translated: it would overwrite every site.
     */
    public function isTranslatable(BaseField $layoutElement, ElementInterface $element): bool
    {
        if ($layoutElement instanceof EntryTitleField) {
            return $element instanceof Entry
                && $element->getType()->titleTranslationMethod !== Field::TRANSLATION_METHOD_NONE;
        }
        if ($layoutElement instanceof TitleField) {
            return $element::isLocalized();
        }
        if ($layoutElement instanceof CustomField) {
            try {
                return $layoutElement->getField()->getIsTranslatable($element);
            } catch (\Throwable) {
                return false;
            }
        }
        return false;
    }

    public function provider(): ProviderInterface
    {
        $key = Plugin::getInstance()->getSettings()->getParsedApiKey();
        return $key !== '' ? new DeepLProvider($key) : new FakeProvider();
    }

    /**
     * Translates one field (always overwrites).
     *
     * @return array{translated: array, skipped: array, failed: array}
     */
    public function translate(BaseField $layoutElement, ElementInterface $from, ElementInterface $to): array
    {
        return $this->translateMany([$this->job($layoutElement, $from, $to, $layoutElement->uid)], false);
    }

    /**
     * Collects a job for every translatable field of $to, descending into Matrix fields shown inline (blocks view).
     * Each job remembers its top-level layout element ("root"): that is the field the editor has to re-render.
     *
     * The nested entries that jobs point at are installed as the Matrix field's cached result, so the translated
     * in-memory entries are exactly what the Matrix input renders afterwards.
     *
     * @return array<int, array{el: BaseField, from: ElementInterface, to: ElementInterface, root: string}>
     */
    /**
     * @param array{nested: ElementInterface, owner: ElementInterface, field: Matrix}|null $card When collecting inside a
     * Matrix card (cards/index view): the card and its owner. Card edits can't ride along with the owner's form, so
     * they're saved into the owner's provisional draft afterwards by saveCards().
     */
    public function collectJobs(ElementInterface $to, ElementInterface $from, ?string $rootUid = null, int $depth = 0, ?array $card = null): array
    {
        $jobs = [];
        $layout = $to->getFieldLayout();
        if (!$layout || $depth > 3) {
            return $jobs;
        }

        foreach ($layout->getVisibleElementsByType(BaseField::class, $to) as $layoutElement) {
            /** @var BaseField $layoutElement */
            $root = $rootUid ?? $layoutElement->uid;

            if ($this->supports($layoutElement) && $this->isTranslatable($layoutElement, $to)) {
                $jobs[] = $this->job($layoutElement, $from, $to, $root) + ['card' => $card];
                continue;
            }

            if ($layoutElement instanceof CustomField) {
                try {
                    $field = $layoutElement->getField();
                } catch (\Throwable) {
                    continue;
                }
                // A Content Block is one nested element with its own fields, edited inline with the owner.
                if ($field instanceof ContentBlockField && !$card) {
                    $block = $to->getFieldValue($field->handle);
                    $blockFrom = $from->getFieldValue($field->handle);
                    if ($block instanceof ElementInterface && $blockFrom instanceof ElementInterface) {
                        array_push($jobs, ...$this->collectJobs($block, $blockFrom, $root, $depth + 1));
                    }
                    continue;
                }
                // Inside a card we only translate the card's own fields: saving the card copies its nested
                // entries from the database, which would drop in-memory translations further down.
                if ($field instanceof Matrix && !$card) {
                    $isCards = $field->viewMode !== Matrix::VIEW_MODE_BLOCKS;
                    foreach ($this->nestedEntries($to, $field) as $nested) {
                        $nestedFrom = $this->counterpart($nested, $from->siteId);
                        if ($nestedFrom) {
                            $nestedCard = $isCards ? ['nested' => $nested, 'owner' => $to, 'field' => $field] : null;
                            array_push($jobs, ...$this->collectJobs($nested, $nestedFrom, $root, $depth + 1, $nestedCard));
                        }
                    }
                }
            }
        }

        return $jobs;
    }

    /**
     * @return array{el: BaseField, from: ElementInterface, to: ElementInterface, root: string}
     */
    public function job(BaseField $layoutElement, ElementInterface $from, ElementInterface $to, string $root): array
    {
        return ['el' => $layoutElement, 'from' => $from, 'to' => $to, 'root' => $root];
    }

    /**
     * Translates the jobs with one provider call per content kind (plain / HTML).
     *
     * @param bool $onlyUntranslated skip fields whose target value already differs from the source
     *             (i.e. someone translated or wrote them already)
     * @return array{translated: array, skipped: array, failed: array<int,string>}
     */
    public function translateMany(array $jobs, bool $onlyUntranslated): array
    {
        $result = ['translated' => [], 'skipped' => [], 'failed' => []];
        if (!$jobs) {
            return $result;
        }

        $languages = Plugin::getInstance()->languages;
        $to = $jobs[0]['to'];
        $from = $jobs[0]['from'];
        $source = $languages->sourceCode($from->getSite());
        $target = $languages->targetCode($to->getSite());
        if ($target === null) {
            throw new UserException(Msg::t('DeepL can’t translate into “{language}”. Pick a language for this site in the plugin settings.', ['language' => $to->getSite()->language]));
        }

        $batches = ['plain' => [], 'html' => []];
        $sources = [];
        $maybeTranslated = [];
        foreach ($jobs as $i => $job) {
            try {
                $src = $this->extract($job['el'], $job['from']);
            } catch (\Throwable $e) {
                $result['failed'][$i] = Msg::forUser($e);
                continue;
            }
            if ($src === null || trim(strip_tags($src['text'])) === '') {
                continue; // nothing to translate
            }
            if ($onlyUntranslated) {
                $current = $this->extract($job['el'], $job['to']);
                if ($current !== null && trim(strip_tags($current['text'])) !== '' && $current['text'] !== $src['text']) {
                    // Looks translated; checked below in case it's still in the source language
                    $maybeTranslated[$i] = $this->plainText($current['text']);
                }
            }
            $sources[$i] = $src;
        }

        $provider = $this->provider();
        if ($maybeTranslated) {
            $leftovers = $this->leftovers($provider, $maybeTranslated, (string)$source, $target);
            foreach (array_keys($maybeTranslated) as $i) {
                if (!in_array($i, $leftovers, true)) {
                    $result['skipped'][] = $jobs[$i];
                    unset($sources[$i]);
                }
            }
        }
        foreach ($sources as $i => $src) {
            $batches[$src['html'] ? 'html' : 'plain'][$i] = $src['text'];
        }

        foreach ($batches as $kind => $texts) {
            if (!$texts) {
                continue;
            }
            $translations = $provider->translate($texts, $source, $target, $kind === 'html');
            foreach ($texts as $i => $_) {
                try {
                    $this->apply($jobs[$i]['el'], $jobs[$i]['to'], $translations[$i], $sources[$i]['entries'] ?? [], $jobs[$i]['from']);
                    $result['translated'][] = $jobs[$i];
                } catch (\Throwable $e) {
                    Craft::warning('Could not apply translation: ' . $e->getMessage(), __METHOD__);
                    $result['failed'][$i] = Msg::forUser($e);
                }
            }
        }

        return $result;
    }

    /**
     * After the title was translated, give the element a slug made from the new title, but only while the slug is
     * still "automatic": empty, a temporary draft slug, the source site's slug, or the slug of the previous title.
     * A slug someone wrote by hand is left alone. Returns the new slug, or null when nothing changed.
     */
    /**
     * Of the fields that differ from the source, which are still written in the source language (left over from
     * before, e.g. an English text on the German site that was edited but never translated).
     *
     * @param array<int,string> $texts plain text keyed by job index
     * @return int[] job indexes to translate after all
     */
    private function leftovers(ProviderInterface $provider, array $texts, string $source, string $target): array
    {
        $sourceLang = strtoupper(explode('-', $source)[0]);
        $targetLang = strtoupper(explode('-', $target)[0]);
        if ($sourceLang === '' || $sourceLang === $targetLang) {
            return [];
        }
        try {
            $detected = $provider->detect($texts, $target);
        } catch (\Throwable $e) {
            Craft::warning('Language detection failed: ' . $e->getMessage(), __METHOD__);
            return [];
        }
        return array_keys(array_filter($detected, fn(?string $lang) => $lang === $sourceLang));
    }

    private function plainText(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)) ?? '');
    }

    public function syncSlug(ElementInterface $to, ElementInterface $from, string $previousTitle): ?string
    {
        if ((string)$to->title === $previousTitle) {
            return null;
        }
        if ($to instanceof Entry && $to->getType()->slugTranslationMethod === Field::TRANSLATION_METHOD_NONE) {
            return null; // one slug shared by all sites
        }

        $language = $to->getSite()->language;
        $current = (string)$to->slug;
        if (!SlugRule::isAutomatic($current, (string)$from->slug, ElementHelper::generateSlug($previousTitle, null, $language))) {
            return null;
        }

        $slug = ElementHelper::generateSlug((string)$to->title, null, $language);
        if ($slug === '' || $slug === $current) {
            return null;
        }
        $to->slug = $slug;
        return $slug;
    }

    /**
     * Saves translated Matrix cards into their owner's provisional draft, the same way Craft does when a card is
     * edited in its slideout: a card still shared with the live entry is duplicated into the draft (keeping a
     * link to the live card via canonicalId), so the live card stays untouched until the entry is saved.
     *
     * @param array[] $jobs Translated jobs from translateMany()
     * @return array{saved: int, failed: string[]}
     */
    public function saveCards(array $jobs): array
    {
        $cards = [];
        foreach ($jobs as $job) {
            if (!empty($job['card'])) {
                $key = spl_object_id($job['card']['nested']);
                $cards[$key] ??= $job['card'] + ['els' => []];
                $cards[$key]['els'][] = $job['el'];
            }
        }

        $saved = 0;
        $failed = [];
        $elements = Craft::$app->getElements();
        $owners = [];

        foreach ($cards as $card) {
            /** @var Entry $nested */
            $nested = $card['nested'];
            $owner = $card['owner'];
            try {
                if (!$owner->getIsDerivative()) {
                    throw new UserException(Msg::t('Cards can only be translated into unsaved changes or a draft.'));
                }
                if ($nested->getPrimaryOwnerId() === $owner->id) {
                    // Already this draft's own copy
                    if (!$elements->saveElement($nested, false)) {
                        throw new UserException(implode(' ', $nested->getFirstErrors()));
                    }
                } else {
                    $transaction = Craft::$app->getDb()->beginTransaction();
                    try {
                        $copy = $elements->duplicateElement($nested, [
                            'canonicalId' => $nested->getCanonicalId(),
                            'primaryOwner' => $owner,
                            'owner' => $owner,
                            'propagating' => false,
                            'resaving' => false,
                            'sortOrder' => $nested->getSortOrder(),
                        ]);
                        // Stop sharing the live card with this draft
                        Db::delete(Table::ELEMENTS_OWNERS, ['elementId' => $nested->id, 'ownerId' => $owner->id]);
                        // Save the translations once more on the copy itself, so Craft records them as changes
                        // against the live card; only recorded changes are carried over when the entry is saved.
                        foreach ($card['els'] as $layoutElement) {
                            $copy->setOwner($owner);
                            if ($layoutElement instanceof CustomField) {
                                $handle = $layoutElement->getField()->handle;
                                $copy->setFieldValue($handle, $nested->getFieldValue($handle));
                            } else {
                                $copy->title = $nested->title;
                            }
                        }
                        if (!$elements->saveElement($copy, false)) {
                            throw new UserException(implode(' ', $copy->getFirstErrors()));
                        }
                        $transaction->commit();
                    } catch (\Throwable $e) {
                        $transaction->rollBack();
                        throw $e;
                    }
                }
                $saved++;
                $owners[spl_object_id($owner) . ':' . $card['field']->handle] = [$owner, $card['field']->handle];
            } catch (\Throwable $e) {
                Craft::warning('Could not save translated card: ' . $e->getMessage(), __METHOD__);
                $failed[] = Msg::forUser($e);
            }
        }

        // Make the owners load their cards fresh, so the re-rendered field shows the draft copies
        // and record the Matrix field as changed on the draft (as Craft does when the owner is saved with it dirty),
        // otherwise saving the entry keeps the live cards and drops the copies.
        $userId = Craft::$app->getUser()->getId();
        $now = Db::prepareDateForDb(new \DateTime());
        foreach ($owners as [$owner, $handle]) {
            $field = $owner->getFieldLayout()?->getFieldByHandle($handle);
            if ($field) {
                Db::upsert(Table::CHANGEDFIELDS, [
                    'elementId' => $owner->id,
                    'siteId' => $owner->siteId,
                    'fieldId' => $field->id,
                    'layoutElementUid' => $field->layoutElement->uid,
                    'dateUpdated' => $now,
                    'propagated' => false,
                    'userId' => $userId,
                ]);
            }
            $owner->setFieldValue($handle, null);
        }

        return ['saved' => $saved, 'failed' => $failed];
    }

    /**
     * The nested entries a Matrix input would render, as objects we can modify.
     *
     * @return ElementInterface[]
     */
    private function nestedEntries(ElementInterface $owner, Matrix $field): array
    {
        if ($owner->hasEagerLoadedElements($field->handle)) {
            return $owner->getEagerLoadedElements($field->handle)->all();
        }
        /** @var EntryQuery $query */
        $query = $owner->getFieldValue($field->handle);
        $entries = $query->getCachedResult() ?? (clone $query)
            ->drafts(null)
            ->canonicalsOnly()
            ->status(null)
            ->limit(null)
            ->all();
        $query->setCachedResult($entries);
        return $entries;
    }

    /**
     * The same nested entry in another site. A block that was changed in a draft is a copy with its own ID,
     * so fall back to the block it was copied from.
     */
    private function counterpart(ElementInterface $element, int $siteId): ?ElementInterface
    {
        $find = fn(int $id) => $element::find()
            ->id($id)
            ->siteId($siteId)
            ->status(null)
            ->drafts(null)
            ->provisionalDrafts(null)
            ->one();

        return $find($element->id)
            ?? ($element->getCanonicalId() !== $element->id ? $find($element->getCanonicalId()) : null);
    }

    /**
     * @return array{text: string, html: bool, entries?: list<EntryChunk>}|null
     */
    private function extract(BaseField $layoutElement, ElementInterface $element): ?array
    {
        if ($layoutElement instanceof TitleField) {
            return ['text' => (string)$element->title, 'html' => false];
        }

        /** @var CustomField $layoutElement */
        $field = $layoutElement->getField();
        $value = $element->getFieldValue($field->handle);

        if ($field instanceof PlainText) {
            return ['text' => (string)$value, 'html' => false];
        }

        if ($field instanceof CkeditorField) {
            if ($value === null) {
                return null;
            }
            $chunks = $value->getChunks(false);
            if (!$chunks->contains(fn($chunk) => $chunk instanceof EntryChunk)) {
                return ['text' => (string)$value->getRawContent(), 'html' => true];
            }
            // Nested entries: swap each <craft-entry> for a numbered placeholder, so the text around them is
            // translated in one piece and the same field in another site compares equal when untranslated.
            $html = '';
            $entries = [];
            foreach ($chunks as $chunk) {
                if ($chunk instanceof EntryChunk) {
                    $html .= EntryPlaceholders::placeholder(count($entries));
                    $entries[] = $chunk;
                } else {
                    $html .= $chunk->rawHtml;
                }
            }
            return ['text' => $html, 'html' => true, 'entries' => $entries];
        }

        if ($field instanceof LinkField) {
            if (!$value instanceof LinkData) {
                return null;
            }
            return ['text' => LinkTexts::pack([
                'label' => $field->showLabelField ? $value->getLabel(true) : null,
                'title' => in_array('title', $field->advancedFields, true) ? $value->title : null,
                'ariaLabel' => in_array('ariaLabel', $field->advancedFields, true) ? $value->ariaLabel : null,
            ]), 'html' => true];
        }

        throw new UserException(Msg::t('This field type is not supported.'));
    }

    /**
     * @param EntryChunk[] $entries Nested entries of the source CKEditor value, by placeholder number
     */
    private function apply(BaseField $layoutElement, ElementInterface $element, string $text, array $entries = [], ?ElementInterface $from = null): void
    {
        if ($layoutElement instanceof TitleField) {
            $element->title = $text;
            return;
        }
        /** @var CustomField $layoutElement */
        $field = $layoutElement->getField();
        if ($field instanceof LinkField) {
            $this->applyLink($field, $element, $text, $from);
            return;
        }
        if ($entries) {
            $text = $this->restoreEntries($text, $entries, $element);
        }
        if ($from && $field instanceof CkeditorField) {
            $text = $this->retargetRefs($text, $from->siteId, $element->siteId);
        }
        $element->setFieldValue($field->handle, $text);
    }

    /**
     * Sets a Link field's translated texts. The link itself stays as it is on this site; when it has none yet, the
     * source site's link is used, pointing at the same page on this site when that page exists here.
     */
    private function applyLink(LinkField $field, ElementInterface $element, string $translated, ?ElementInterface $from): void
    {
        $base = $element->getFieldValue($field->handle);
        $retarget = false;
        if (!$base instanceof LinkData && $from) {
            $base = $from->getFieldValue($field->handle);
            $retarget = true;
        }
        if (!$base instanceof LinkData) {
            return;
        }
        // Craft's own serialized form keeps the raw reference tag ({entry:12@1:url}) and every advanced field.
        $value = (array)$field->serializeValue($base, $element);
        if ($retarget && isset($value['value']) && is_string($value['value'])) {
            $value['value'] = $this->retargetRefs($value['value'], $from->siteId, $element->siteId);
        }
        foreach (LinkTexts::unpack($translated) as $part => $text) {
            $value[$part] = $text;
        }
        $element->setFieldValue($field->handle, $value);
    }

    /**
     * Points links to entries, assets and other elements at this site's version of the page, when it exists here.
     */
    private function retargetRefs(string $text, int $fromSiteId, int $toSiteId): string
    {
        $elements = Craft::$app->getElements();
        return SiteRefs::retarget($text, $fromSiteId, $toSiteId, function(string $handle, int $id) use ($elements, $toSiteId) {
            $type = $elements->getElementTypeByRefHandle($handle);
            if (!$type || !$type::isLocalized()) {
                return false;
            }
            $linked = $type::find()->id($id)->siteId($toSiteId)->status(null)->one();
            return $linked ? $linked->getUrl() : false;
        });
    }

    private int $entryDepth = 0;

    /**
     * Replaces the placeholders in translated CKEditor HTML with translated copies of the source's nested entries.
     *
     * Like Craft's own "Copy value from site" for CKEditor, each nested entry is duplicated into the target site
     * (nested entries of a per-site CKEditor field belong to one site), and the copy's own fields are translated.
     * The copy is saved, but it's only used once the owner is saved with this field value; Craft removes copies
     * that end up unused the next time the owner is saved.
     *
     * @param EntryChunk[] $entries
     */
    private function restoreEntries(string $html, array $entries, ElementInterface $owner): string
    {
        $ids = [];
        foreach ($entries as $i => $chunk) {
            $source = $chunk->getEntry();
            if (!$source) {
                continue;
            }
            $copy = Craft::$app->getElements()->duplicateElement($source, ['siteId' => $owner->siteId]);
            if ($this->entryDepth < 3) {
                $this->entryDepth++;
                try {
                    $jobs = $this->collectJobs($copy, $source);
                    if ($jobs && $this->translateMany($jobs, false)['translated']) {
                        Craft::$app->getElements()->saveElement($copy, false);
                    }
                } finally {
                    $this->entryDepth--;
                }
            }
            $ids[$i] = $copy->id;
        }

        return EntryPlaceholders::restore($html, $ids);
    }
}
