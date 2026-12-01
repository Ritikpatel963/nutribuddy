<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Sanitizes admin-authored rich-text HTML using a strict tag and attribute allowlist.
 */
final class HtmlSanitizer
{
    /** @var array<int, string> */
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'mark', 'small',
        'sup', 'sub', 'span', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'hr', 'a', 'img',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'figure', 'figcaption',
    ];

    /** @var array<int, string> */
    private const DROP_WITH_CHILDREN = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select',
        'option', 'meta', 'link', 'base', 'noscript', 'template',
    ];

    /** @var array<string, array<int, string>> */
    private const ALLOWED_ATTRS = [
        '*' => ['class', 'title', 'aria-label'],
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height', 'loading'],
        'th' => ['colspan', 'rowspan', 'scope'],
        'td' => ['colspan', 'rowspan'],
    ];

    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // Fast path when content contains no HTML tags or entities to sanitize.
        if (! str_contains($html, '<')) {
            return e($html);
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        try {
            $wrapped = '<?xml encoding="utf-8" ?><html><body><div data-nb-root="1">' . $html . '</div></body></html>';
            if (! $dom->loadHTML($wrapped, LIBXML_NONET)) {
                return e($html);
            }

            $root = null;
            foreach ($dom->getElementsByTagName('div') as $candidate) {
                if ($candidate->getAttribute('data-nb-root') === '1') {
                    $root = $candidate;
                    break;
                }
            }

            if (! $root instanceof DOMElement) {
                return '';
            }

            self::sanitizeChildren($root);

            $output = '';
            foreach ($root->childNodes as $child) {
                $output .= $dom->saveHTML($child) ?: '';
            }

            return $output;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function sanitizeChildren(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($child);
                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_WITH_CHILDREN, true)) {
                $parent->removeChild($child);
                continue;
            }

            self::sanitizeChildren($child);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                self::unwrapElement($parent, $child);
                continue;
            }

            self::sanitizeAttributes($child, $tag);
        }
    }

    private static function unwrapElement(DOMNode $parent, DOMElement $element): void
    {
        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }
        $parent->removeChild($element);
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $allowed = array_merge(self::ALLOWED_ATTRS['*'], self::ALLOWED_ATTRS[$tag] ?? []);
        $toRemove = [];

        foreach ($element->attributes as $attr) {
            $name = strtolower($attr->nodeName);
            if (str_starts_with($name, 'on') || ! in_array($name, $allowed, true)) {
                $toRemove[] = $attr->nodeName;
                continue;
            }

            if (($name === 'href' || $name === 'src') && ! self::isSafeUrl($attr->nodeValue, $name === 'src')) {
                $toRemove[] = $attr->nodeName;
            }
        }

        foreach ($toRemove as $attrName) {
            $element->removeAttribute($attrName);
        }

        if ($tag === 'a' && strtolower($element->getAttribute('target')) === '_blank') {
            $element->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private static function isSafeUrl(?string $value, bool $isImageSource): bool
    {
        if ($value === null) {
            return false;
        }

        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = preg_replace('/[\x00-\x20\x7f]+/', '', $decoded) ?? '';
        if ($normalized === '') {
            return false;
        }

        if (str_starts_with($normalized, '/') && ! str_starts_with($normalized, '//')) {
            return true;
        }

        if (! $isImageSource && str_starts_with($normalized, '#')) {
            return true;
        }

        $scheme = parse_url($normalized, PHP_URL_SCHEME);
        if ($scheme === null || $scheme === false) {
            return ! str_contains($normalized, ':');
        }

        $allowedSchemes = $isImageSource
            ? ['http', 'https']
            : ['http', 'https', 'mailto', 'tel'];

        return in_array(strtolower((string) $scheme), $allowedSchemes, true);
    }
}
