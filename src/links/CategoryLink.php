<?php

namespace thekitchenagency\nexus\links;

use Craft;
use craft\elements\Category;
use thekitchenagency\nexus\base\ElementLinkType;
use thekitchenagency\nexus\models\Link;

class CategoryLink extends ElementLinkType
{
    public static function displayName(): string
    {
        return Craft::t('tka-nexus', 'Category');
    }

    public static function elementType(): string
    {
        return Category::class;
    }

    public function renderInputHtml(Link $link, array $context): string
    {
        if (!class_exists(Category::class)) {
            return '';
        }

        return parent::renderInputHtml($link, $context);
    }
}
