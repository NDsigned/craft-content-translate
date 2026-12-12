<?php

namespace ndsigned\contenttranslate;

use Craft;
use craft\base\Element;
use craft\base\ElementInterface;
use craft\base\Model;
use craft\base\NestedElementInterface;
use craft\base\Plugin as BasePlugin;
use craft\events\DefineFieldActionsEvent;
use craft\events\DefineHtmlEvent;
use craft\events\DefineMenuItemsEvent;
use craft\fieldlayoutelements\BaseField;
use craft\helpers\Cp;
use craft\helpers\ElementHelper;
use craft\helpers\Html;
use craft\helpers\StringHelper;
use craft\models\Site;
use ndsigned\contenttranslate\models\Settings;
use ndsigned\contenttranslate\services\FieldTranslator;
use ndsigned\contenttranslate\services\Languages;
use ndsigned\contenttranslate\support\SiteLabel;
use ndsigned\contenttranslate\web\assets\editor\EditorAsset;
use yii\base\Event;

/**
 * @property-read FieldTranslator $fieldTranslator
 * @property-read Languages $languages
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    public bool $hasCpSettings = true;

    public static function config(): array
    {
        return [
            'components' => [
                'fieldTranslator' => FieldTranslator::class,
                'languages' => Languages::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        if (!Craft::$app->getRequest()->getIsCpRequest()) {
            return;
        }

        // Add "Translate from {site}" items to each translatable field's action menu.
        Event::on(
            BaseField::class,
            BaseField::EVENT_DEFINE_ACTION_MENU_ITEMS,
            function(DefineFieldActionsEvent $event) {
                /** @var BaseField $layoutElement */
                $layoutElement = $event->sender;
                $items = $this->menuItems($layoutElement, $event->element, $event->static);
                if ($items) {
                    $event->items = [...$items, ...($event->items ? [['type' => 'hr']] : []), ...$event->items];
                }
            }
        );

        // "Translate all from {site}" in the element editor header.
        Event::on(
            Element::class,
            Element::EVENT_DEFINE_ADDITIONAL_BUTTONS,
            function(DefineHtmlEvent $event) {
                /** @var ElementInterface $element */
                $element = $event->sender;
                $event->html .= $this->translateAllButton($element);
            }
        );

        // Nested entries (e.g. Matrix cards) are edited in a side panel, which shows no header buttons:
        // offer "Translate all" in the element's own action menu there instead.
        Event::on(
            Element::class,
            Element::EVENT_DEFINE_ACTION_MENU_ITEMS,
            function(DefineMenuItemsEvent $event) {
                /** @var ElementInterface $element */
                $element = $event->sender;
                if ($element instanceof NestedElementInterface && $element->getOwnerId()) {
                    $items = $this->translateAllMenuItems($element);
                    if ($items) {
                        $event->items = [...$items, ...($event->items ? [['type' => 'hr']] : []), ...$event->items];
                    }
                }
            }
        );

        Craft::$app->onInit(function() {
            if (!Craft::$app->getUser()->getIsGuest() && !Craft::$app->getRequest()->getAcceptsJson()) {
                Craft::$app->getView()->registerAssetBundle(EditorAsset::class);
                Craft::$app->getView()->registerTranslations('content-translate', [
                    'Could not find the element editor.',
                    'Translation failed.',
                ]);
            }
        });
    }

    /**
     * Mirrors the conditions Craft uses for its own "Copy value from site…" item.
     */
    private function menuItems(BaseField $layoutElement, ?ElementInterface $element, bool $static): array
    {
        if (
            $static ||
            !$element?->id ||
            !$layoutElement->uid ||
            !Craft::$app->getIsMultiSite() ||
            !$this->fieldTranslator->isTranslatable($layoutElement, $element) ||
            !$this->fieldTranslator->supports($layoutElement)
        ) {
            return [];
        }

        $namespace = Craft::$app->getView()->getNamespace();
        $namespace = ($namespace && $namespace !== 'fields')
            ? StringHelper::removeRight($namespace, '[fields]')
            : null;

        $items = [];
        foreach ($this->sourceSites($element) as $site) {
            $items[] = [
                'icon' => 'language',
                'label' => Craft::t('content-translate', 'Translate from {site}', ['site' => self::siteLabel($site)]),
                'attributes' => [
                    'data' => [
                        'ct-translate' => true,
                        'element-id' => $element->id,
                        'from-site-id' => $site->id,
                        'layout-element' => $layoutElement->uid,
                        'namespace' => $namespace,
                    ],
                ],
            ];
        }

        return $items;
    }

    private static function siteLabel(Site $site): string
    {
        return SiteLabel::format($site->getName(), $site->language, Craft::$app->language);
    }

    private function translateAllButton(ElementInterface $element): string
    {
        if (!$element->id || !Craft::$app->getIsMultiSite() || $element->getIsRevision()) {
            return '';
        }
        $sources = $this->sourceSites($element);
        if (!$sources) {
            return '';
        }

        $data = fn(Site $site) => [
            'ct-translate-all' => true,
            'element-id' => $element->id,
            'from-site-id' => $site->id,
        ];

        if (count($sources) === 1) {
            $site = $sources[0];
            return Html::button(Html::encode(Craft::t('content-translate', 'Translate from {site}', ['site' => self::siteLabel($site)])), [
                'type' => 'button',
                'class' => ['btn', 'ct-translate-all-btn'],
                'data' => [...$data($site), 'icon' => 'language'],
            ]);
        }

        return Cp::disclosureMenu(array_map(fn(Site $site) => [
            'icon' => 'language',
            'label' => Craft::t('content-translate', 'From {site}', ['site' => self::siteLabel($site)]),
            'attributes' => ['data' => $data($site)],
        ], $sources), [
            'buttonLabel' => Craft::t('content-translate', 'Translate'),
            'buttonAttributes' => ['class' => ['btn', 'ct-translate-all-btn'], 'data' => ['icon' => 'language']],
        ]);
    }

    private function translateAllMenuItems(ElementInterface $element): array
    {
        if (!$element->id || !Craft::$app->getIsMultiSite() || $element->getIsRevision()) {
            return [];
        }
        return array_map(fn(Site $site) => [
            'id' => 'action-ct-translate-all-' . $site->handle,
            'icon' => 'language',
            'label' => Craft::t('content-translate', 'Translate all from {site}', ['site' => self::siteLabel($site)]),
            'attributes' => ['data' => [
                'ct-translate-all' => true,
                'ct-exact' => true,
                'element-id' => $element->getCanonicalId(),
                'from-site-id' => $site->id,
            ]],
        ], $this->sourceSites($element));
    }

    /**
     * Sites the element exists in, that the user can edit, in a different language. Primary site first.
     *
     * @return Site[]
     */
    private function sourceSites(ElementInterface $element): array
    {
        if ($this->languages->targetCode($element->getSite()) === null) {
            return [];
        }
        $editable = array_flip(ElementHelper::editableSiteIdsForElement($element));
        $sites = [];
        foreach (array_keys(ElementHelper::siteStatusesForElement($element, true)) as $siteId) {
            if ($siteId == $element->siteId || !isset($editable[$siteId])) {
                continue;
            }
            $site = Craft::$app->getSites()->getSiteById($siteId);
            if ($site && !$this->languages->sameLanguage($site, $element->getSite())) {
                $sites[] = $site;
            }
        }
        usort($sites, fn(Site $a, Site $b) => [!$a->primary, $a->sortOrder] <=> [!$b->primary, $b->sortOrder]);
        return $sites;
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('content-translate/_settings.twig', [
            'settings' => $this->getSettings(),
            'languages' => $this->languages,
            'sites' => Craft::$app->getSites()->getAllSites(),
            'excludableFields' => $this->fieldTranslator->excludableFields(),
        ]);
    }
}
