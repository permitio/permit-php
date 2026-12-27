<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\Internal\Http\Query;
use Permit\Internal\Json\Write;
use Permit\NotSet;

/** @internal The filters of a list by attributes: a query parameter such as attr_tier for each. */
final class AttributeFilters
{
    /** The API writes a whole decimal below this with ".0", and others without. */
    private const float FIRST_WITHOUT_FRACTION = 1e16;

    /**
     * Returns the query. The API compares texts, so a value is sent as the API writes it. An
     * empty array would let everything through.
     *
     * @param array<array-key, mixed>|NotSet $attributes A text, a number or a boolean by name
     * @throws \InvalidArgumentException If there is none, a name is blank, or a value is
     *     something else
     */
    public static function query(#[\SensitiveParameter] array|NotSet $attributes): Query
    {
        if ($attributes === NotSet::Value) {
            return Query::of([]);
        }
        if ($attributes === []) {
            throw new \InvalidArgumentException(
                'attributes is empty, which names nothing to look for. Leave it out to get all.',
            );
        }
        $texts = [];
        foreach ($attributes as $name => $value) {
            Arguments::text('The name of an attribute', (string) $name);
            $place = Write::place('attributes', $name);
            $texts["attr_{$name}"] = match (true) {
                \is_float($value) => self::decimal($place, $value),
                \is_string($value) => Write::text($value, $place),
                \is_int($value), \is_bool($value) => $value,
                default => throw new \InvalidArgumentException(
                    "{$place} is a value of the type " . get_debug_type($value)
                        . ', and not a text, a number or a boolean.',
                ),
            };
        }

        return Query::of($texts);
    }

    private static function decimal(string $place, float $value): string
    {
        if (!is_finite($value)) {
            throw new \InvalidArgumentException("{$place} is not a finite number.");
        }
        $text = Query::decimal($value);
        $isWhole = !str_contains($text, '.') && abs($value) < self::FIRST_WITHOUT_FRACTION;

        return $isWhole ? "{$text}.0" : $text;
    }
}
