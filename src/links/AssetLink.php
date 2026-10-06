<?php

namespace thekitchenagency\nexus\links;

use Craft;
use craft\elements\Asset;
use thekitchenagency\nexus\base\ElementLinkType;
use thekitchenagency\nexus\models\Link;

class AssetLink extends ElementLinkType
{
    public static function displayName(): string
    {
        return Craft::t('tka-nexus', 'Asset');
    }

    public static function elementType(): string
    {
        return Asset::class;
    }

    public function getTitle(Link $link): ?string
    {
        if (!empty($link->customText)) {
            return $link->customText;
        }

        $asset = $this->getElement($link);
        if (!$asset) {
            return null;
        }

        return $asset->title ?: $asset->filename;
    }

    public static function jsClass(): ?string
    {
        return 'Craft.AssetSelectInput';
    }
}
