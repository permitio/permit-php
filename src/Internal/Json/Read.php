<?php

declare(strict_types=1);

namespace Permit\Internal\Json;

use Permit\Secret;

/**
 * Checks the values of a decoded reply. Each reader takes a value and its place in the reply.
 *
 * @internal
 */
final class Read
{
    private const string TIME = '/\A(\d{4}-\d\d-\d\d)[Tt](\d\d:\d\d:\d\d)(?:(\.\d{1,6})\d*)?'
        . '([Zz]|[+-]\d\d:?\d\d)?\z/';

    public static function string(mixed $value, string $path): string
    {
        return \is_string($value) ? $value : throw self::isNot('a text', $path);
    }

    public static function integer(mixed $value, string $path): int
    {
        return \is_int($value) ? $value : throw self::isNot('an integer of 64 bits', $path);
    }

    public static function boolean(mixed $value, string $path): bool
    {
        return \is_bool($value) ? $value : throw self::isNot('true or false', $path);
    }

    /** Reads a time. One without a zone is in UTC, as the API means it. */
    public static function time(mixed $value, string $path): \DateTimeImmutable
    {
        if (
            !\is_string($value)
            || preg_match(self::TIME, $value, $part, PREG_UNMATCHED_AS_NULL) !== 1
        ) {
            throw self::isNot('a time', $path);
        }
        [, $date, $clock, $fraction, $zone] = $part;
        $text = "{$date}T{$clock}{$fraction}" . ($zone ?? 'Z');
        try {
            $time = new \DateTimeImmutable($text);
        } catch (\Exception) {
            throw self::isNot('a time', $path);
        }

        // PHP takes February 30 for March 2.
        return $time->format('Y-m-d H:i:s') === "{$date} {$clock}"
            ? $time
            : throw self::isNot('a time', $path);
    }

    /**
     * Returns any JSON value, with objects as arrays. An object that an array can't tell from a
     * list stays an object: one without names, or with the names 0, 1, 2.
     */
    public static function any(#[\SensitiveParameter] mixed $value, string $path): mixed
    {
        if (\is_array($value)) {
            return self::listOf(self::any(...))($value, $path);
        }
        if (!$value instanceof \stdClass) {
            return $value;
        }
        $fields = self::object($value, $path);

        return array_is_list($fields) ? (object) $fields : $fields;
    }

    /**
     * Returns an object with any content, such as the attributes of a user.
     *
     * @return array<array-key, mixed>
     */
    public static function object(#[\SensitiveParameter] mixed $value, string $path): array
    {
        return self::mapOf(self::any(...))($value, $path);
    }

    /**
     * @template T
     * @param callable(mixed, string): T $item
     * @return \Closure(mixed, string): list<T>
     */
    public static function listOf(callable $item): \Closure
    {
        return static function (
            #[\SensitiveParameter]
            mixed $value,
            string $path,
        ) use ($item): array {
            if (!\is_array($value)) {
                throw self::isNot('a list', $path);
            }
            $items = [];
            foreach ($value as $index => $one) {
                $items[] = $item($one, "{$path}[{$index}]");
            }

            return $items;
        };
    }

    /**
     * @template T
     * @param callable(mixed, string): T $item
     * @return \Closure(mixed, string): array<array-key, T>
     */
    public static function mapOf(callable $item): \Closure
    {
        return static function (
            #[\SensitiveParameter]
            mixed $value,
            string $path,
        ) use ($item): array {
            $items = [];
            foreach (self::fields($value, $path)->all() as $name => $one) {
                $items[$name] = $item($one, "{$path}.*");
            }

            return $items;
        };
    }

    public static function secret(#[\SensitiveParameter] mixed $value, string $path): Secret
    {
        return \is_string($value) ? new Secret($value) : throw self::isNot('a text', $path);
    }

    /**
     * Reads one text or a list of texts, always as a list.
     *
     * @return list<string>
     */
    public static function texts(mixed $value, string $path): array
    {
        return self::listOf(self::string(...))(\is_string($value) ? [$value] : $value, $path);
    }

    /**
     * Reads a page: a list, or an object with the list in `data` and perhaps the counts.
     *
     * @template T
     * @param callable(mixed, string): T $item
     * @return \Closure(mixed, string): array{items: list<T>, totalCount: ?int, pageCount: ?int}
     */
    public static function page(callable $item): \Closure
    {
        return static function (
            #[\SensitiveParameter]
            mixed $value,
            string $path,
        ) use ($item): array {
            if (\is_array($value)) {
                $items = self::listOf($item)($value, $path);

                return ['items' => $items, 'totalCount' => null, 'pageCount' => null];
            }
            if (!$value instanceof \stdClass) {
                throw self::isNot('a list or a page', $path);
            }
            $in = self::fields($value, $path);

            return [
                'items' => $in->required('data', self::listOf($item)),
                'totalCount' => $in->optional('total_count', self::integer(...)),
                'pageCount' => $in->optional('page_count', self::integer(...)),
            ];
        };
    }

    /**
     * Reads the items of a page.
     *
     * @template T
     * @param callable(mixed, string): T $item
     * @return \Closure(mixed, string): list<T>
     */
    public static function items(callable $item): \Closure
    {
        $page = self::page($item);

        return static fn(
            #[\SensitiveParameter]
            mixed $value,
            string $path,
        ): array => $page($value, $path)['items'];
    }

    public static function fields(#[\SensitiveParameter] mixed $value, string $path): Fields
    {
        return $value instanceof \stdClass
            ? new Fields($value, $path)
            : throw self::isNot('an object', $path);
    }

    public static function isNot(string $expected, string $path): InvalidReply
    {
        return InvalidReply::at($path, "is not {$expected}");
    }
}
