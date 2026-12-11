<?php

namespace quicktranslate\services;

use craft\base\ElementInterface;
use craft\base\Field;
use craft\elements\Entry;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\ckeditor\data\Entry as EntryChunk;
use craft\ckeditor\Field as CkeditorField;
use craft\fieldlayoutelements\BaseField;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\TitleField;
use craft\elements\db\EntryQuery;
use craft\fields\Matrix;
use craft\fields\PlainText;
use craft\helpers\ElementHelper;
use quicktranslate\Plugin;
use quicktranslate\providers\DeepLProvider;
use quicktranslate\providers\FakeProvider;
use quicktranslate\providers\ProviderInterface;
use yii\base\Component;
use yii\base\Exception;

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
        return $field instanceof PlainText || $field instanceof CkeditorField;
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
    public function collectJobs(ElementInterface $to, ElementInterface $from, ?string $rootUid = null, int $depth = 0): array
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
                $jobs[] = $this->job($layoutElement, $from, $to, $root);
                continue;
            }

            if ($layoutElement instanceof CustomField) {
                try {
                    $field = $layoutElement->getField();
                } catch (\Throwable) {
                    continue;
                }
                if ($field instanceof Matrix && $field->viewMode === Matrix::VIEW_MODE_BLOCKS) {
                    foreach ($this->nestedEntries($to, $field) as $nested) {
                        $nestedFrom = $this->counterpart($nested, $from->siteId);
                        if ($nestedFrom) {
                            array_push($jobs, ...$this->collectJobs($nested, $nestedFrom, $root, $depth + 1));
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
            throw new Exception("No translation target for the language “{$to->getSite()->language}”.");
        }

        $batches = ['plain' => [], 'html' => []];
        foreach ($jobs as $i => $job) {
            try {
                $src = $this->extract($job['el'], $job['from']);
            } catch (Exception $e) {
                $result['failed'][$i] = $e->getMessage();
                continue;
            }
            if ($src === null || trim(strip_tags($src['text'])) === '') {
                continue; // nothing to translate
            }
            if ($onlyUntranslated) {
                $current = $this->extract($job['el'], $job['to']);
                if ($current !== null && trim(strip_tags($current['text'])) !== '' && $current['text'] !== $src['text']) {
                    $result['skipped'][] = $job;
                    continue;
                }
            }
            $batches[$src['html'] ? 'html' : 'plain'][$i] = $src['text'];
        }

        $provider = $this->provider();
        foreach ($batches as $kind => $texts) {
            if (!$texts) {
                continue;
            }
            $translations = $provider->translate($texts, $source, $target, $kind === 'html');
            foreach ($texts as $i => $_) {
                $this->apply($jobs[$i]['el'], $jobs[$i]['to'], $translations[$i]);
                $result['translated'][] = $jobs[$i];
            }
        }

        return $result;
    }

    /**
     * After the title was translated, give the element a slug made from the new title, but only while the slug is
     * still "automatic": empty, a temporary draft slug, the source site's slug, or the slug of the previous title.
     * A slug someone wrote by hand is left alone. Returns the new slug, or null when nothing changed.
     */
    public function syncSlug(ElementInterface $to, ElementInterface $from, string $previousTitle): ?string
    {
        if (!property_exists($to, 'slug') || (string)$to->title === $previousTitle) {
            return null;
        }
        if ($to instanceof Entry && $to->getType()->slugTranslationMethod === Field::TRANSLATION_METHOD_NONE) {
            return null; // one slug shared by all sites
        }

        $language = $to->getSite()->language;
        $current = (string)$to->slug;
        $automatic = $current === ''
            || str_starts_with($current, '__temp_')
            || $current === (string)$from->slug
            || $current === ElementHelper::generateSlug($previousTitle, null, $language);
        if (!$automatic) {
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
     * The nested entries a blocks-view Matrix input would render, as objects we can modify.
     *
     * @return Entry[]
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
     * @return array{text: string, html: bool}|null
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
            if ($value->getChunks(false)->contains(fn($chunk) => $chunk instanceof EntryChunk)) {
                throw new Exception('Fields with nested entries are not supported yet.');
            }
            return ['text' => (string)$value->getRawContent(), 'html' => true];
        }

        throw new Exception('This field type is not supported.');
    }

    private function apply(BaseField $layoutElement, ElementInterface $element, string $text): void
    {
        if ($layoutElement instanceof TitleField) {
            $element->title = $text;
            return;
        }
        /** @var CustomField $layoutElement */
        $element->setFieldValue($layoutElement->getField()->handle, $text);
    }
}
