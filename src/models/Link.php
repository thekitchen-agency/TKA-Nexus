<?php

namespace thekitchenagency\nexus\models;

use Craft;
use craft\base\ElementInterface;
use craft\base\Model;
use craft\helpers\Html;
use craft\helpers\Template;
use craft\helpers\UrlHelper;
use thekitchenagency\nexus\base\LinkTypeInterface;
use thekitchenagency\nexus\Nexus;
use Twig\Markup;

class Link extends Model implements \JsonSerializable, \Stringable
{
    public ?string $type = null;
    public ?string $value = null;
    public ?int $elementId = null;
    public ?int $siteId = null;
    public ?string $customText = null;
    public ?string $title = null;
    public ?string $target = null;
    public ?string $style = null;
    public ?string $icon = null;
    public ?string $anchor = null;
    public ?array $utmParams = [];
    public ?string $subject = null;
    public ?string $body = null;
    public ?string $message = null;
    public ?string $ariaLabel = null;
    public bool $relNofollow = false;
    public bool $relSponsored = false;
    public bool $relUgc = false;
    public ?array $customAttributes = [];

    private const ALLOWED_TARGETS = ['_self', '_blank', '_parent', '_top'];
    private const BLOCKED_ATTRIBUTE_NAMES = ['href', 'formaction', 'src', 'srcdoc'];

    protected ?LinkTypeInterface $_linkType = null;
    protected ?ElementInterface $_element = null;
    protected bool $_elementLoaded = false;

    public function rules(): array
    {
        return [
            [['type', 'value', 'customText', 'title', 'target', 'style', 'icon', 'anchor', 'subject', 'body', 'message', 'ariaLabel'], 'string'],
            [['target'], 'in', 'range' => self::ALLOWED_TARGETS, 'skipOnEmpty' => true],
            [['elementId', 'siteId'], 'integer'],
            [['relNofollow', 'relSponsored', 'relUgc'], 'boolean'],
            [['utmParams', 'customAttributes'], 'safe'],
        ];
    }

    public function getLinkType(): ?LinkTypeInterface
    {
        if ($this->_linkType === null && $this->type) {
            $this->_linkType = Nexus::getInstance()->getService()->getLinkType($this->type);
        }
        return $this->_linkType;
    }

    public function getUrl(): ?string
    {
        if (!$this->type) {
            return null;
        }

        $linkType = $this->getLinkType();
        return $linkType ? $linkType->getUrl($this) : null;
    }

    public function getText(): ?string
    {
        if (!empty($this->customText)) {
            return $this->customText;
        }

        $linkType = $this->getLinkType();
        if ($linkType) {
            $title = $linkType->getTitle($this);
            if (!empty($title)) {
                return $title;
            }
        }

        return $this->getUrl();
    }

    public function getElement(): ?ElementInterface
    {
        if (!$this->_elementLoaded) {
            $linkType = $this->getLinkType();
            $this->_element = $linkType ? $linkType->getElement($this) : null;
            $this->_elementLoaded = true;
        }
        return $this->_element;
    }

    public function setElement(?ElementInterface $element): void
    {
        $this->_element = $element;
        $this->_elementLoaded = true;
        if ($element) {
            $this->elementId = (int) $element->id;
            $this->siteId = (int) $element->siteId;
        }
    }

    public function getElementId(): ?int
    {
        if ($this->elementId) {
            return (int) $this->elementId;
        }
        $linkType = $this->getLinkType();
        return $linkType ? $linkType->getElementId($this) : null;
    }

    public function getIsExternal(): bool
    {
        $url = $this->getUrl();
        if (!$url) {
            return false;
        }

        if (str_starts_with($url, 'mailto:') || str_starts_with($url, 'tel:') || str_starts_with($url, '#')) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return false;
        }

        $siteHost = parse_url(Craft::$app->getSites()->getCurrentSite()->baseUrl, PHP_URL_HOST);
        return strtolower($host) !== strtolower((string) $siteHost);
    }

    public function getIsActive(): bool
    {
        $url = $this->getUrl();
        if (!$url) {
            return false;
        }

        $currentUrl = Craft::$app->getRequest()->getAbsoluteUrl();
        $currentPath = Craft::$app->getRequest()->getPathInfo();

        if ($url === $currentUrl || $url === '/' . $currentPath || $url === $currentPath) {
            return true;
        }

        return false;
    }

    public function getIsAsset(): bool
    {
        return $this->type === 'asset' || ($this->getElement() instanceof \craft\elements\Asset);
    }

    public function getExtension(): ?string
    {
        $element = $this->getElement();
        if ($element instanceof \craft\elements\Asset) {
            return strtoupper((string) $element->getExtension());
        }
        return null;
    }

    public function getFileSize(): ?int
    {
        $element = $this->getElement();
        if ($element instanceof \craft\elements\Asset) {
            return (int) $element->size;
        }
        return null;
    }

    public function getFormattedFileSize(): ?string
    {
        $size = $this->getFileSize();
        if ($size !== null && $size > 0) {
            return Craft::$app->getFormatter()->asShortSize($size);
        }
        return null;
    }

    public function getMimeType(): ?string
    {
        $element = $this->getElement();
        if ($element instanceof \craft\elements\Asset) {
            return (string) $element->mimeType;
        }
        return null;
    }

    public function getIsDownload(): bool
    {
        return $this->getIsAsset();
    }

    /**
     * Resolve the effective link target, defaulting external links and assets to `_blank`.
     */
    public function getEffectiveTarget(?string $overrideTarget = null): ?string
    {
        $candidate = $overrideTarget !== null && $overrideTarget !== '' ? $overrideTarget : $this->target;
        if ($candidate !== null && $candidate !== '') {
            return in_array($candidate, self::ALLOWED_TARGETS, true) ? $candidate : null;
        }

        if ($this->getIsExternal() || $this->getIsAsset()) {
            return '_blank';
        }

        return null;
    }

    /**
     * Compute the compiled rel attribute based on target and SEO flags.
     */
    public function getRel(?string $target = null): ?string
    {
        $parts = [];
        $effectiveTarget = $this->getEffectiveTarget($target);

        if ($effectiveTarget === '_blank') {
            $parts[] = 'noopener';
            $parts[] = 'noreferrer';
        }

        if ($this->relNofollow) {
            $parts[] = 'nofollow';
        }

        if ($this->relSponsored) {
            $parts[] = 'sponsored';
        }

        if ($this->relUgc) {
            $parts[] = 'ugc';
        }

        return !empty($parts) ? implode(' ', array_unique($parts)) : null;
    }

    public function getIsEmpty(): bool
    {
        if (empty($this->type)) {
            return true;
        }

        if (!empty($this->elementId)) {
            return false;
        }

        if ($this->value !== null && trim((string) $this->value) !== '') {
            return false;
        }

        if (!empty($this->customText) || !empty($this->anchor)) {
            return false;
        }

        return true;
    }

    /**
     * Render the full <a> HTML tag with intelligent attributes.
     */
    public function link(array $attributes = []): Markup
    {
        return $this->render($attributes);
    }

    public function render(array $attributes = []): Markup
    {
        $url = $this->sanitizeUrl($this->getUrl());
        if (!$url) {
            return Template::raw('');
        }

        $text = $attributes['text'] ?? $this->getText();
        unset($attributes['text']);

        // Handle appendFileInfo option for asset downloads
        $appendFileInfo = $attributes['appendFileInfo'] ?? false;
        unset($attributes['appendFileInfo']);

        if ($appendFileInfo && $this->getIsAsset()) {
            $ext = $this->getExtension();
            $size = $this->getFormattedFileSize();
            $infoParts = array_filter([$ext, $size]);
            if (!empty($infoParts)) {
                $text .= ' (' . implode(', ', $infoParts) . ')';
            }
        }

        $defaultAttributes = [
            'href' => $url,
        ];

        // Handle target (defaults to _blank for external links and assets when unset)
        $overrideTarget = isset($attributes['target']) && is_string($attributes['target']) ? $attributes['target'] : null;
        $target = $this->getEffectiveTarget($overrideTarget);
        if ($target) {
            $defaultAttributes['target'] = $target;
        }

        // Handle rel (always enforce noopener noreferrer when target is _blank)
        $rel = $attributes['rel'] ?? $this->getRel($target);
        if ($rel && $target === '_blank') {
            $relParts = preg_split('/\s+/', trim((string) $rel), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $rel = implode(' ', array_unique(array_merge(['noopener', 'noreferrer'], $relParts)));
        }
        if ($rel) {
            $defaultAttributes['rel'] = $rel;
            if (isset($attributes['rel'])) {
                $attributes['rel'] = $rel;
            }
        }

        // Handle download attribute
        if (isset($attributes['download'])) {
            if ($attributes['download'] === true) {
                $defaultAttributes['download'] = '';
                unset($attributes['download']);
            }
        }

        // Handle button style classes
        if ($this->style && !isset($attributes['class'])) {
            $defaultAttributes['class'] = 'btn btn-' . $this->style;
        } elseif ($this->style && isset($attributes['class'])) {
            if (!str_contains($attributes['class'], 'btn-' . $this->style)) {
                $attributes['class'] = trim($attributes['class'] . ' btn-' . $this->style);
            }
        }

        // Handle title / aria-label
        if (!empty($this->title) && !isset($attributes['title'])) {
            $defaultAttributes['title'] = $this->title;
        }
        if (!empty($this->ariaLabel) && !isset($attributes['aria-label'])) {
            $defaultAttributes['aria-label'] = $this->ariaLabel;
        }

        // Merge custom attributes (filter out unsafe event handlers and URI attributes)
        if (!empty($this->customAttributes) && is_array($this->customAttributes)) {
            foreach ($this->customAttributes as $key => $val) {
                if ($val === null || $val === '' || !is_string($key)) {
                    continue;
                }
                if (!$this->isSafeAttributeName($key)) {
                    continue;
                }
                $defaultAttributes[$key] = $val;
            }
        }

        $finalAttributes = array_merge($defaultAttributes, $attributes);

        // Render HTML tag
        $html = Html::tag('a', Html::encode($text), $finalAttributes);
        return Template::raw($html);
    }

    private function sanitizeUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $normalized = preg_replace('/[\x00-\x20]+/', '', $url);
        if (preg_match('/^(?:javascript|vbscript|data):/i', $normalized)) {
            return null;
        }

        return $url;
    }

    private function isSafeAttributeName(string $name): bool
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_:-]*$/', $name)) {
            return false;
        }

        $lower = strtolower($name);
        if (str_starts_with($lower, 'on') || in_array($lower, self::BLOCKED_ATTRIBUTE_NAMES, true)) {
            return false;
        }

        return true;
    }

    /**
     * Render the icon if set.
     */
    public function renderIcon(array $options = []): Markup
    {
        if (empty($this->icon)) {
            return Template::raw('');
        }

        $iconHtml = Nexus::getInstance()->getIcons()->render($this->icon, $options);
        return Template::raw($iconHtml);
    }

    public function __toString(): string
    {
        return (string) ($this->getUrl() ?? '');
    }

    public function jsonSerialize(): array
    {
        return [
            'type' => $this->type,
            'value' => $this->value,
            'elementId' => $this->elementId,
            'siteId' => $this->siteId,
            'customText' => $this->customText,
            'title' => $this->title,
            'target' => $this->target,
            'style' => $this->style,
            'icon' => $this->icon,
            'anchor' => $this->anchor,
            'utmParams' => $this->utmParams,
            'subject' => $this->subject,
            'body' => $this->body,
            'message' => $this->message,
            'ariaLabel' => $this->ariaLabel,
            'relNofollow' => (bool) $this->relNofollow,
            'relSponsored' => (bool) $this->relSponsored,
            'relUgc' => (bool) $this->relUgc,
            'customAttributes' => $this->customAttributes,
        ];
    }
}
