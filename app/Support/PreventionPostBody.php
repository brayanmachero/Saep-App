<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class PreventionPostBody
{
    private const BLOCKS = ['p', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote'];

    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'option', 'img', 'video', 'audio', 'source', 'link', 'meta', 'base', 'template', 'noscript'];

    private const COLORS = ['#fff3b0', '#d3f4de', '#d8eaff', '#203348', '#bc453e', '#1d747b', '#6d4ab0'];

    public static function sanitize(?string $html): ?string
    {
        if (! is_string($html) || trim($html) === '') {
            return null;
        }
        $body = self::document($html)->getElementsByTagName('body')->item(0);
        $safe = self::children($body);

        return trim(self::text($safe)) === '' ? null : $safe;
    }

    public static function text(?string $html): string
    {
        if (! $html) {
            return '';
        }
        $body = self::document($html)->getElementsByTagName('body')->item(0);
        $walk = function (DOMNode $node) use (&$walk): string {
            if ($node->nodeType === XML_TEXT_NODE) {
                return $node->nodeValue ?? '';
            }
            if ($node->nodeName === 'br') {
                return "\n";
            }
            $text = '';
            foreach ($node->childNodes as $child) {
                $text .= $walk($child);
            }

            return in_array($node->nodeName, self::BLOCKS, true) ? "\n".$text."\n" : $text;
        };

        return trim(preg_replace('/\n{3,}/u', "\n\n", str_replace("\xc2\xa0", ' ', $walk($body))));
    }

    public static function render(?string $html, ?string $plain): string
    {
        return $html !== null ? (self::sanitize($html) ?? '') : nl2br(e($plain ?? ''));
    }

    public static function preview(string $html, int $limit = 240): string
    {
        $doc = self::document(self::sanitize($html) ?? '');
        $body = $doc->getElementsByTagName('body')->item(0);
        $remaining = $limit;
        $trim = function (DOMNode $node) use (&$trim, &$remaining): void {
            foreach (iterator_to_array($node->childNodes) as $child) {
                if ($remaining <= 0) {
                    $node->removeChild($child);
                } elseif ($child->nodeType === XML_TEXT_NODE) {
                    $text = $child->nodeValue ?? '';
                    $length = mb_strlen($text);
                    if ($length > $remaining) {
                        $child->nodeValue = mb_substr($text, 0, $remaining).'…';
                    }
                    $remaining -= $length;
                } else {
                    $trim($child);
                }
            }
        };
        $trim($body);
        $result = '';
        foreach ($body->childNodes as $child) {
            $result .= $doc->saveHTML($child);
        }

        return $result;
    }

    private static function document(string $html): DOMDocument
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $doc;
    }

    private static function children(?DOMNode $node, int $depth = 0): string
    {
        if (! $node || $depth > 80) {
            return '';
        }
        $result = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $result .= htmlspecialchars(str_replace("\xc2\xa0", ' ', $child->nodeValue ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP, true)) {
                continue;
            }
            $inner = self::children($child, $depth + 1);
            $tag = ['b' => 'strong', 'i' => 'em', 'strike' => 's', 'div' => 'p', 'h1' => 'h2', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3'][$tag] ?? $tag;
            if (! in_array($tag, [...self::BLOCKS, 'br', 'strong', 'em', 'u', 's', 'span', 'mark', 'a'], true)) {
                $result .= $inner;

                continue;
            }
            if ($tag === 'br') {
                $result .= '<br>';

                continue;
            }
            $attributes = '';
            if ($tag === 'a') {
                $href = trim($child->getAttribute('href'));
                if (! preg_match('~^(https?://|mailto:)~i', $href) || preg_match('/[\x00-\x20\x7f]/', $href)) {
                    $result .= $inner;

                    continue;
                }
                $attributes = ' href="'.htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" target="_blank" rel="noopener noreferrer"';
            }
            $styles = [];
            foreach (explode(';', $child->getAttribute('style')) as $declaration) {
                $parts = explode(':', $declaration, 2);
                if (count($parts) !== 2) {
                    continue;
                }
                $property = strtolower(trim($parts[0]));
                $color = self::color(trim($parts[1]));
                if (in_array($property, ['color', 'background-color'], true) && $color) {
                    $styles[$property] = $property.':'.$color;
                }
            }
            if ($styles) {
                $attributes .= ' style="'.implode(';', $styles).'"';
            }
            // Only reconstructed tags and explicit attributes reach the output.
            $result .= '<'.$tag.$attributes.'>'.$inner.'</'.$tag.'>';
        }

        return $result;
    }

    private static function color(string $value): ?string
    {
        $value = strtolower($value);
        if (preg_match('/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/', $value, $m)) {
            if (max((int) $m[1], (int) $m[2], (int) $m[3]) > 255) {
                return null;
            }
            $value = sprintf('#%02x%02x%02x', $m[1], $m[2], $m[3]);
        }

        return in_array($value, self::COLORS, true) ? $value : null;
    }
}
