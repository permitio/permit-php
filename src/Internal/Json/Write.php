<?php

declare(strict_types=1);

namespace Permit\Internal\Json;

use Permit\Internal\Arguments;
use Permit\Model;
use Permit\NotSet;
use Permit\ProxyConfigSecret;
use Permit\Secret;

/**
 * Turns a request body into JSON, and refuses what JSON or the API can't hold.
 *
 * @internal
 */
final class Write
{
    private const int MAX_LEVELS = 200;
    private const int MAX_PLACE = 200;

    /** What json_decode() reads. A copy of a reply can have more levels than a request. */
    private const int MAX_COPIED_LEVELS = 512;

    private const string TOO_DEEP = 'has more than 200 levels';
    private const int FLAGS = JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION
        | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    // The API stores a number with a fraction or an exponent if it is between these two.
    private const float LEAST = -9223372036854775808.0;
    private const float GREATEST = 18446744073709551616.0;

    /**
     * Returns the JSON text of a body.
     *
     * @param string $name What a message calls the body
     * @param bool $anyNumber True for a decision, which stores nothing. Else the API sets a limit.
     * @throws \InvalidArgumentException If a value has no form in JSON, or the API can't store it
     */
    public static function encode(
        #[\SensitiveParameter]
        mixed $body,
        string $name,
        bool $anyNumber = false,
    ): string {
        $plain = self::plain($body, $name, 0, $anyNumber);

        // plain() counts the body as level 0, and json_encode() as level 1.
        return json_encode($plain, self::FLAGS, self::MAX_LEVELS + 1);
    }

    /**
     * Returns a map of a request as an object, also if it is empty.
     *
     * @param array<array-key, mixed>|NotSet|null $map
     * @throws \InvalidArgumentException If it is a list
     */
    public static function map(
        string $name,
        #[\SensitiveParameter]
        array|NotSet|null $map,
    ): \stdClass|NotSet|null {
        if (!\is_array($map)) {
            return $map;
        }

        return $map !== [] && array_is_list($map)
            ? throw new \InvalidArgumentException("{$name} is a list. Give each value a name.")
            : (object) $map;
    }

    /**
     * Returns a copy of a map of a caller, which then can't change it: a part of the map can be an
     * object or a reference that the caller still has, and uses for the next check.
     *
     * @template TKey of array-key
     * @param array<TKey, mixed> $map
     * @return array<TKey, mixed>
     * @throws \InvalidArgumentException If it is a list or has too many levels
     */
    public static function copied(string $name, #[\SensitiveParameter] array $map): array
    {
        self::map($name, $map);

        return self::copy($name, $map);
    }

    /**
     * Does the same for a map that can have the names 0, 1, 2, as in a reply.
     *
     * @template TKey of array-key
     * @param array<TKey, mixed> $values
     * @return array<TKey, mixed>
     * @throws \InvalidArgumentException If it has too many levels
     */
    public static function copy(
        string $name,
        #[\SensitiveParameter]
        array $values,
        int $level = 0,
    ): array {
        // An object can hold itself, and then has no end.
        if ($level > self::MAX_COPIED_LEVELS) {
            throw self::refused($name, self::TOO_DEEP);
        }
        $copy = [];
        foreach ($values as $key => $value) {
            $copy[$key] = match (true) {
                \is_array($value) => self::copy($name, $value, $level + 1),
                $value instanceof \stdClass
                    => (object) self::copy($name, (array) $value, $level + 1),
                default => $value,
            };
        }

        return $copy;
    }

    /**
     * Returns a map of a reply as an object. It can have the names 0, 1, 2, which map() takes for a
     * list.
     *
     * @param array<array-key, mixed>|null $map
     */
    public static function object(?array $map): ?\stdClass
    {
        return $map === null ? null : (object) $map;
    }

    /**
     * Returns a map of a request as an object, or NotSet without a value. The PDP takes a map that
     * is empty for one that is left out.
     *
     * @param array<array-key, mixed> $map One that map() took, or that a reply had
     */
    public static function unlessEmpty(#[\SensitiveParameter] array $map): \stdClass|NotSet
    {
        return $map === [] ? NotSet::Value : (object) $map;
    }

    /**
     * Returns a list as it is.
     *
     * @param array<array-key, mixed>|NotSet|null $list
     * @return list<mixed>|NotSet|null
     * @throws \InvalidArgumentException If it has names
     */
    public static function list(
        string $name,
        #[\SensitiveParameter]
        array|NotSet|null $list,
    ): array|NotSet|null {
        return \is_array($list) ? Arguments::list($name, $list) : $list;
    }

    /**
     * Returns the key or ID of a field as it is. A blank one names nothing.
     *
     * @throws \InvalidArgumentException If it is blank, not valid UTF-8, or the text form of a
     *     model
     */
    public static function filled(string $name, string|NotSet|null $key): string|NotSet|null
    {
        return \is_string($key) ? Arguments::text($name, $key, 'Give its key or ID.') : $key;
    }

    /**
     * Does the same for a field that the API requires: it is null if the caller left it out.
     *
     * @throws \InvalidArgumentException If it is blank, not valid UTF-8, or the text form of a
     *     model
     */
    public static function filledOrNull(string $name, string|NotSet $key): ?string
    {
        $key = self::filled($name, $key);

        return $key === NotSet::Value ? null : $key;
    }

    /**
     * Refuses a field that was left out, although null clears it and the API asks for it.
     *
     * @throws \InvalidArgumentException If the value is not set
     */
    public static function decided(
        string $model,
        string $name,
        #[\SensitiveParameter]
        mixed $value,
    ): void {
        if ($value === NotSet::Value) {
            throw new \InvalidArgumentException(
                "{$model} needs {$name}. Give a value, or null to clear it.",
            );
        }
    }

    /**
     * Returns the fields of a model. Refuses one with a model in place of its key, because a bulk
     * call skips a key that does not exist. Attributes keep any text.
     *
     * @throws \InvalidArgumentException If a field is the text form of a model
     */
    public static function named(Model $model, string $path): \stdClass
    {
        $fields = $model->jsonSerialize();
        foreach ((array) $fields as $name => $value) {
            if (\is_string($value) && Arguments::isModel($value)) {
                throw self::refused(
                    self::place($path, $name),
                    'is the text form of a model. Pass the key that the model has',
                );
            }
        }

        return $fields;
    }

    /**
     * Returns a text that JSON and a URL can hold.
     *
     * @throws \InvalidArgumentException If it is not valid UTF-8
     */
    public static function text(#[\SensitiveParameter] string $text, string $path): string
    {
        return preg_match('//u', $text) === 1
            ? $text
            : throw self::refused($path, 'is not valid UTF-8');
    }

    /**
     * Returns the place of a value for a message. A name with other characters than a key is shown
     * as *.
     *
     * @throws \InvalidArgumentException If the name is not valid UTF-8
     */
    public static function place(string $path, int|string $name): string
    {
        if (\is_int($name)) {
            return "{$path}[{$name}]";
        }
        if (preg_match('//u', $name) !== 1) {
            throw self::refused($path, 'has a name that is not valid UTF-8');
        }

        return $path . '.' . (preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $name) === 1 ? $name : '*');
    }

    /** Returns a value that json_encode() writes as it is. */
    private static function plain(
        #[\SensitiveParameter]
        mixed $value,
        string $path,
        int $level,
        bool $anyNumber,
    ): mixed {
        if ($level > self::MAX_LEVELS) {
            throw self::refused($path, self::TOO_DEEP);
        }
        if ($value instanceof ProxyConfigSecret) {
            $value = $value->wire();
            $value = \is_array($value) ? (object) $value : $value;
        }

        return match (true) {
            $value === null, \is_bool($value), \is_int($value) => $value,
            \is_string($value) => self::text($value, $path),
            \is_float($value) => self::number($value, $path, $anyNumber),
            \is_array($value) => self::items($value, $path, $level, $anyNumber),
            $value instanceof Secret => self::credential($value, $path),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \stdClass => self::fields($value, $path, $level, $anyNumber),
            $value instanceof Model
                => self::fields(self::named($value, $path), $path, $level, $anyNumber),
            default => throw self::refused(
                $path,
                'has the type ' . get_debug_type($value) . ', which JSON has no form for',
            ),
        };
    }

    /**
     * Returns the text of a credential. Refuses one that a caller made of the text form of a
     * Secret, because it would take the place of the credential that the API has.
     */
    private static function credential(
        #[\SensitiveParameter]
        Secret $secret,
        string $path,
    ): string {
        $text = self::text($secret->reveal(), $path);

        return str_contains($text, (string) $secret)
            ? throw self::refused(
                $path,
                'has the text form of a Secret. Pass what its method reveal() returns',
            )
            : $text;
    }

    private static function number(
        #[\SensitiveParameter]
        float $number,
        string $path,
        bool $anyNumber,
    ): float {
        if (!is_finite($number)) {
            throw self::refused($path, 'is not a finite number');
        }

        return $anyNumber || ($number > self::LEAST && $number < self::GREATEST)
            ? $number
            : throw self::refused(
                $path,
                'is a number outside -2^63 to 2^64-1. Send a larger number as text',
            );
    }

    /**
     * Returns an object as an array where JSON gives the same, because json_encode() leaves out a
     * property with a name that starts with NUL.
     *
     * @return array<array-key, mixed>|\stdClass
     */
    private static function fields(
        #[\SensitiveParameter]
        \stdClass $object,
        string $path,
        int $level,
        bool $anyNumber,
    ): array|\stdClass {
        $fields = self::items((array) $object, $path, $level, $anyNumber);

        return array_is_list($fields) ? (object) $fields : $fields;
    }

    /**
     * @param array<array-key, mixed> $items
     * @return array<array-key, mixed>
     */
    private static function items(
        #[\SensitiveParameter]
        array $items,
        string $path,
        int $level,
        bool $anyNumber,
    ): array {
        $plain = [];
        foreach ($items as $name => $item) {
            $plain[$name] = self::plain($item, self::place($path, $name), $level + 1, $anyNumber);
        }

        return $plain;
    }

    private static function refused(string $path, string $problem): \InvalidArgumentException
    {
        $place = \strlen($path) > self::MAX_PLACE
            ? substr($path, 0, self::MAX_PLACE - 3) . '...'
            : $path;

        return new \InvalidArgumentException("{$place} {$problem}.");
    }
}
