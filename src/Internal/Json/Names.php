<?php

declare(strict_types=1);

namespace Permit\Internal\Json;

/**
 * Finds a name that one object has twice. ext-json keeps the last one and says nothing.
 *
 * @internal
 */
final class Names
{
    /**
     * It uses no pattern, because PCRE gives up on long texts, and a scan that stops early would
     * say "no" about the rest. It ends at the last byte, or it throws.
     *
     * @param string $json A text that json_decode() has accepted
     * @throws InvalidReply If the end of the text is not the end of its objects
     */
    public static function twice(#[\SensitiveParameter] string $json): bool
    {
        $length = \strlen($json);
        // The names of the open object, and of the objects around it.
        $names = [];
        $around = [];
        $at = strcspn($json, '"{}');
        while ($at < $length) {
            $byte = $json[$at];
            if ($byte === '{') {
                $around[] = $names;
                $names = [];
                ++$at;
            } elseif ($byte === '}') {
                $names = array_pop($around) ?? throw self::broken();
                ++$at;
            } else {
                $end = self::endOfText($json, $at + 1, $length);
                $next = $end + 1 + strspn($json, " \t\r\n", $end + 1);
                if ($next < $length && $json[$next] === ':') {
                    $name = self::text(substr($json, $at + 1, $end - $at - 1));
                    if (isset($names[$name])) {
                        return true;
                    }
                    $names[$name] = true;
                }
                $at = $next;
            }
            $at += strcspn($json, '"{}', $at);
        }

        return $around === [] ? false : throw self::broken();
    }

    /** Returns the place of the quote that ends a text. */
    private static function endOfText(
        #[\SensitiveParameter]
        string $json,
        int $at,
        int $length,
    ): int {
        while ($at < $length) {
            $at += strcspn($json, '"\\', $at);
            if ($at < $length && $json[$at] === '"') {
                return $at;
            }
            // The backslash and the character that it escapes.
            $at += 2;
        }

        throw self::broken();
    }

    /** Returns a text without its escapes. */
    private static function text(#[\SensitiveParameter] string $raw): string
    {
        if (!str_contains($raw, '\\')) {
            return $raw;
        }
        $text = json_decode('"' . $raw . '"');

        return \is_string($text) ? $text : throw self::broken();
    }

    private static function broken(): InvalidReply
    {
        return new InvalidReply('the body is not valid JSON');
    }
}
