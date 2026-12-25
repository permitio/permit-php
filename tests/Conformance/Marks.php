<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

use Permit\Tests\Support\Unsupported;

/** Reads the marks of a wire case, which stand for values that JSON does not have. */
final class Marks
{
    /**
     * Returns a new copy of a value, with what the marks stand for.
     *
     * @param array<string, string> $secrets The texts that the mark `$secret` names
     * @throws Unsupported If PHP has no such integer
     */
    public static function read(mixed $value, array $secrets): mixed
    {
        $read = static fn(mixed $item): mixed => self::read($item, $secrets);
        if (\is_array($value)) {
            return array_map($read, $value);
        }
        if (!$value instanceof \stdClass) {
            return $value;
        }
        $fields = (array) $value;
        $mark = self::nameOfMark($fields);
        if ($mark === '$data') {
            $fields = $fields[$mark] instanceof \stdClass
                ? (array) $fields[$mark]
                : throw new BadCase('The mark $data has no object.');
            $mark = null;
        }

        return $mark === null
            ? (object) array_map($read, $fields)
            : self::meaning($mark, $fields[$mark], $secrets);
    }

    /**
     * Returns the only name of an object, if it starts with `$`.
     *
     * @param array<array-key, mixed> $fields
     */
    public static function nameOfMark(array $fields): ?string
    {
        $name = array_key_first($fields);

        return \count($fields) === 1 && \is_string($name) && str_starts_with($name, '$')
            ? $name
            : null;
    }

    /** @param array<string, string> $secrets */
    private static function meaning(string $mark, mixed $text, array $secrets): string|int|float
    {
        if (!\is_string($text)) {
            throw new BadCase("The mark {$mark} has no text.");
        }

        return match ($mark) {
            '$int' => (string) (int) $text === $text
                ? (int) $text
                : throw new Unsupported('wide_integers'),
            '$float' => match ($text) {
                'nan' => NAN,
                'inf' => INF,
                '-inf' => -INF,
                default => (float) $text,
            },
            '$bytes' => (string) base64_decode($text, true),
            '$secret' => $secrets[$text] ?? throw new BadCase("There is no secret {$text}."),
            default => throw new BadCase("There is no mark {$mark}."),
        };
    }
}
