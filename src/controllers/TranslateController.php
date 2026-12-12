<?php

namespace ndsigned\contenttranslate\controllers;

use Craft;
use craft\base\ElementInterface;
use craft\fieldlayoutelements\BaseField;
use craft\helpers\Html;
use craft\web\Controller;
use ndsigned\contenttranslate\Plugin;
use ndsigned\contenttranslate\support\Msg;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

/**
 * Same flow as Craft's ElementsController::actionCopyValuesFromSite(), with a translation step:
 * values are set on the in-memory element and the re-rendered fields are returned. Nothing is saved;
 * the element editor picks the changes up and autosaves them to the user's provisional draft.
 */
class TranslateController extends Controller
{
    /**
     * Translate one field (from its action menu). Always overwrites.
     */
    public function actionField(): Response
    {
        [$element, $fromElement] = $this->loadElements();
        $translator = Plugin::getInstance()->fieldTranslator;

        $layoutElementUid = $this->request->getRequiredBodyParam('layoutElementUid');
        $layoutElement = $element->getFieldLayout()?->getElementByUid($layoutElementUid);
        if (!$layoutElement instanceof BaseField || !$translator->supports($layoutElement) || !$translator->isTranslatable($layoutElement, $element)) {
            throw new BadRequestHttpException("Invalid layout element UUID: $layoutElementUid");
        }

        $previousTitle = (string)$element->title;
        try {
            $result = $translator->translate($layoutElement, $fromElement, $element);
        } catch (\Throwable $e) {
            Craft::warning('Translation failed: ' . $e->getMessage(), __METHOD__);
            return $this->asFailure(Msg::forUser($e));
        }
        if ($result['failed']) {
            return $this->asFailure(reset($result['failed']));
        }
        if (!$result['translated']) {
            return $this->asFailure(Craft::t('content-translate', 'Nothing to translate: this field is empty in {site}.', [
                'site' => $fromElement->getSite()->getName(),
            ]));
        }

        $slug = $translator->syncSlug($element, $fromElement, $previousTitle);
        $rendered = $this->renderFields([$layoutElement], $element);

        return $this->asSuccess(Craft::t('content-translate', 'Field translated.'), [
            'fieldHtml' => reset($rendered),
            'slug' => $slug,
            'headHtml' => $this->getView()->getHeadHtml(),
            'bodyHtml' => $this->getView()->getBodyHtml(),
        ]);
    }

    /**
     * Translate every supported, translatable, visible field. Fields whose value already differs from the
     * source (someone translated or rewrote them) are left alone unless `overwrite` is set.
     */
    public function actionAll(): Response
    {
        [$element, $fromElement] = $this->loadElements();
        $translator = Plugin::getInstance()->fieldTranslator;
        $overwrite = (bool)$this->request->getBodyParam('overwrite', false);

        $previousTitle = (string)$element->title;
        try {
            $jobs = $translator->collectJobs($element, $fromElement);
            // Only one card (its menu on the owner's page)
            if ($nestedId = (int)$this->request->getBodyParam('nestedId')) {
                $jobs = array_values(array_filter($jobs, fn(array $job) => !empty($job['card']) && $job['card']['nested']->getCanonicalId() === $nestedId));
            }
            $result = $translator->translateMany($jobs, !$overwrite);
            $cards = $translator->saveCards($result['translated']);
        } catch (\Throwable $e) {
            Craft::warning('Translation failed: ' . $e->getMessage(), __METHOD__);
            return $this->asFailure(Msg::forUser($e));
        }

        $translated = count($result['translated']);
        $skipped = count($result['skipped']);
        $failed = count($result['failed']);

        $parts = [Craft::t('content-translate', '{num, plural, =0{No fields} =1{1 field} other{# fields}} translated.', ['num' => $translated])];
        if ($skipped) {
            $parts[] = Craft::t('content-translate', '{num, plural, =1{1 field was} other{# fields were}} already translated and left alone.', ['num' => $skipped]);
        }
        if ($failed) {
            $parts[] = Craft::t('content-translate', '{num, plural, =1{1 field} other{# fields}} could not be translated.', ['num' => $failed]);
        }

        if ($cards['failed']) {
            $parts[] = Craft::t('content-translate', '{num, plural, =1{1 card} other{# cards}} could not be saved: {error}', ['num' => count($cards['failed']), 'error' => $cards['failed'][0]]);
        }

        return $this->asSuccess(implode(' ', $parts), [
            'slug' => $translator->syncSlug($element, $fromElement, $previousTitle),
            'fields' => $this->renderFields($this->roots($result['translated'], $element), $element),
            'headHtml' => $this->getView()->getHeadHtml(),
            'bodyHtml' => $this->getView()->getBodyHtml(),
            'translated' => $translated,
            'skipped' => $skipped,
        ]);
    }

    /**
     * @return array{ElementInterface, ElementInterface} [target element (as edited), source-site element]
     */
    private function loadElements(): array
    {
        $this->requireCpRequest();
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $request = $this->request;
        $elementId = (int)$request->getRequiredBodyParam('elementId');
        $siteId = (int)$request->getRequiredBodyParam('siteId');
        $fromSiteId = (int)$request->getRequiredBodyParam('fromSiteId');

        $sites = Craft::$app->getSites();
        $site = $sites->getSiteById($siteId);
        $fromSite = $sites->getSiteById($fromSiteId);
        if (!$site || !$fromSite || $siteId === $fromSiteId) {
            throw new BadRequestHttpException('Invalid site ID.');
        }
        $this->requirePermission("editSite:$site->uid");
        $this->requirePermission("editSite:$fromSite->uid");

        $elements = Craft::$app->getElements();
        $element = $elements->getElementById($elementId, null, $siteId);
        if (!$element || $element->getIsRevision()) {
            throw new BadRequestHttpException('No element was identified by the request.');
        }
        if (!$elements->canSave($element, static::currentUser())) {
            throw new ForbiddenHttpException('User not authorized to edit this element.');
        }

        $fromElement = $element::find()
            ->id($element->id)
            ->siteId($fromSiteId)
            ->status(null)
            ->drafts(null)
            ->provisionalDrafts(null)
            ->one();
        if (!$fromElement) {
            throw new BadRequestHttpException('The element does not exist in the source site.');
        }

        return [$element, $fromElement];
    }

    /**
     * Top-level fields to re-render: a translated field inside a Matrix block re-renders the whole Matrix field.
     *
     * @return BaseField[]
     */
    private function roots(array $jobs, ElementInterface $element): array
    {
        $layout = $element->getFieldLayout();
        $roots = [];
        foreach ($jobs as $job) {
            $roots[$job['root']] ??= $layout?->getElementByUid($job['root']);
        }
        return array_values(array_filter($roots, fn($el) => $el instanceof BaseField));
    }

    /**
     * @param BaseField[] $layoutElements
     * @return array<string,string> field HTML keyed by layout element UID
     */
    private function renderFields(array $layoutElements, ElementInterface $element): array
    {
        $namespace = $this->request->getBodyParam('namespace');
        $view = $this->getView();
        $out = [];
        foreach ($layoutElements as $layoutElement) {
            $html = $view->namespaceInputs(fn(): ?string => $layoutElement->formHtml($element), $namespace);
            if ($html) {
                $out[$layoutElement->uid] = Html::modifyTagAttributes($html, [
                    'data' => ['layout-element' => $layoutElement->uid],
                ]);
            }
        }
        return $out;
    }
}
