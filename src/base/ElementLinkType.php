<?php

namespace thekitchenagency\nexus\base;

use Craft;
use craft\base\ElementInterface;
use craft\helpers\Cp;
use thekitchenagency\nexus\models\Link;

abstract class ElementLinkType extends BaseLinkType
{
    abstract public static function elementType(): string;

    public static function jsClass(): ?string
    {
        return null;
    }

    public function getElement(Link $link): ?ElementInterface
    {
        $id = $this->getElementId($link);
        if (!$id) {
            return null;
        }

        $elementType = static::elementType();
        $query = $elementType::find()->id($id)->anyStatus();

        if ($link->siteId) {
            $query->siteId($link->siteId);
        } else {
            $query->siteId('*');
        }

        $element = $query->one();

        // Fallback: If not found in designated site, look in any site
        if (!$element && $link->siteId) {
            $element = $elementType::find()->id($id)->anyStatus()->siteId('*')->one();
        }

        return $element;
    }

    public function getElementId(Link $link): ?int
    {
        if ($link->elementId) {
            return (int) $link->elementId;
        }

        if (is_numeric($link->value)) {
            return (int) $link->value;
        }

        return null;
    }

    public function getUrl(Link $link): ?string
    {
        $element = $this->getElement($link);
        if (!$element) {
            return null;
        }

        $url = $element->getUrl();

        if ($url && $link->anchor) {
            $anchor = ltrim($link->anchor, '#');
            $url .= '#' . $anchor;
        }

        return $url;
    }

    public function getTitle(Link $link): ?string
    {
        if (!empty($link->customText)) {
            return $link->customText;
        }

        $element = $this->getElement($link);
        return $element ? (string) ($element->title ?? $element->slug ?? (string) $element->id) : null;
    }

    public function renderInputHtml(Link $link, array $context): string
    {
        $elementType = static::elementType();
        $typeHandle = static::identifier();
        $element = ($link->type === $typeHandle) ? $this->getElement($link) : null;
        $elements = $element ? [$element] : [];
        $sources = $context['sources'] ?? null;

        $view = Craft::$app->getView();
        $id = $view->formatInputId($context['name'] . '-elements-' . $typeHandle);

        $isMultiSite = Craft::$app->getIsMultiSite();
        $isLocalized = $elementType::isLocalized();
        $showSiteMenu = $isLocalized && $isMultiSite;

        $config = [
            'id' => $id,
            'name' => $context['name'] . '[elements][' . $typeHandle . ']',
            'elements' => $elements,
            'elementType' => $elementType,
            'limit' => 1,
            'viewMode' => 'list',
            'showSiteMenu' => $showSiteMenu,
        ];

        if ($showSiteMenu) {
            $currentSiteId = $link->siteId ?: (Craft::$app->getRequest()->getIsCpRequest() ? Cp::requestedSite()?->id : null);
            if ($currentSiteId) {
                $config['modalSettings'] = [
                    'matchSiteBeforeDisablingElement' => true,
                    'siteId' => (int) $currentSiteId,
                ];
            }
        }

        if (!empty($sources) && $sources !== ['*'] && $sources !== '*') {
            $config['sources'] = $sources;
        }

        if (static::jsClass()) {
            $config['jsClass'] = static::jsClass();
        }

        $namespacedId = $view->namespaceInputId($id);

        $view->registerJsWithVars(fn($namespacedId) => <<<JS
(() => {
    const container = $('#' + $namespacedId);
    const bindSelect = () => {
        const elementSelect = container.data('elementSelect');
        if (elementSelect) {
            elementSelect.on('selectElements', (ev) => {
                if (ev.elements && ev.elements.length > 0) {
                    const selected = ev.elements[0];
                    const nexusContainer = container.closest('.nexus-field-container');
                    const siteInput = nexusContainer.find('.nexus-site-value');
                    if (siteInput.length && selected.siteId) {
                        siteInput.val(selected.siteId);
                    }
                }
            });
            elementSelect.on('removeElements', () => {
                const nexusContainer = container.closest('.nexus-field-container');
                const siteInput = nexusContainer.find('.nexus-site-value');
                if (siteInput.length) {
                    siteInput.val('');
                }
            });
        } else {
            setTimeout(bindSelect, 50);
        }
    };
    bindSelect();
})();
JS, [
            'namespacedId' => $namespacedId,
        ]);

        return $view->renderTemplate('_includes/forms/elementSelect', $config);
    }
}
