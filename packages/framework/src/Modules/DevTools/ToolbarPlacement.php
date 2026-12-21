<?php

declare(strict_types=1);

namespace Atom\Modules\DevTools;

/** @internal */
final class ToolbarPlacement
{
    private const string TAG = <<<'REGEX'
        ~\G<(/?)([a-z][^\s/<>]*+|!doctype)((?:[^"'<>]++|"[^"]*"|'[^']*')*+)>~i
        REGEX;
    private const string ATTRIBUTE = <<<'REGEX'
        ~([^\s=/>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?~
        REGEX;
    private const array TEXT_ELEMENTS = ["script", "style", "textarea", "title", "iframe", "noscript", "noembed", "noframes", "xmp"];
    private const array VOID_ELEMENTS = ["area", "base", "br", "col", "embed", "hr", "img", "input", "link", "meta", "source", "track", "wbr"];

    // Locate a byte boundary without reserializing the application's HTML.
    public static function offset(string $html): ?int
    {
        if (!str_starts_with(ltrim($html), "<")) {
            return null;
        }

        $offset = 0;
        $body = false;
        $templates = 0;
        $root = null;
        while (($start = strpos($html, "<", $offset)) !== false) {
            if (substr_compare($html, "<!--", $start, 4) === 0) {
                $end = strpos($html, "-->", $start + 4);
                if ($end === false) {
                    return null;
                }
                $offset = $end + 3;
                continue;
            }
            if (!preg_match(self::TAG, $html, $tag, 0, $start)) {
                if (preg_match("~\G<[a-z!/?]~i", $html, $unused, 0, $start)) {
                    return null;
                }
                $offset = $start + 1;
                continue;
            }

            $offset = $start + strlen($tag[0]);
            $name = strtolower($tag[2]);
            if ($tag[1] === "/") {
                if ($name === "template" && $templates > 0) {
                    --$templates;
                } elseif ($name === "body" && $body && $templates === 0) {
                    return $root ?? $start;
                }
                continue;
            }

            if ($name === "plaintext") {
                return null;
            }
            if (in_array($name, self::TEXT_ELEMENTS, true)) {
                if (!preg_match("~</$name\s*>~i", $html, $endTag, PREG_OFFSET_CAPTURE, $offset)) {
                    return null;
                }
                $offset = $endTag[0][1] + strlen($endTag[0][0]);
            } elseif ($name === "template") {
                ++$templates;
            } elseif ($templates === 0 && $name === "body") {
                $body = true;
            } elseif ($body && $templates === 0 && stripos($tag[3], "atom") !== false) {
                preg_match_all(self::ATTRIBUTE, $tag[3], $attributes, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
                foreach ($attributes as $attribute) {
                    $key = strtolower($attribute[1]);
                    if ($key === "id" && ($attribute[2] ?? $attribute[3] ?? $attribute[4]) === "atom-devtools") {
                        return null;
                    }
                    // Atom navigation replaces only the contents of the update root.
                    if ($key === "atom:update-root" && !in_array($name, self::VOID_ELEMENTS, true)) {
                        $root ??= $offset;
                    }
                }
            }
        }
        return null;
    }
}
