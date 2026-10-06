<?php

namespace thekitchenagency\nexus\links;

use Craft;
use craft\elements\Entry;
use thekitchenagency\nexus\base\ElementLinkType;
use thekitchenagency\nexus\models\Link;

class EntryLink extends ElementLinkType
{
    public static function displayName(): string
    {
        return Craft::t('tka-nexus', 'Entry');
    }

    public static function elementType(): string
    {
        return Entry::class;
    }
}
