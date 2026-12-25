<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\Internal\Json\Write;

/** @internal The context of a client, which every decision sends. */
final readonly class Context
{
    /** @var array<array-key, mixed> */
    private array $shared;

    /**
     * Copies the values, so that a reference or an object that the application still has, and the
     * context of a call, can't change them.
     *
     * @param array<array-key, mixed> $shared One that Write::encode() took, so it has an end
     */
    public function __construct(#[\SensitiveParameter] array $shared)
    {
        $this->shared = array_map(self::copied(...), $shared);
    }

    /** @return array<array-key, mixed> */
    public function __debugInfo(): array
    {
        return Dump::of(get_object_vars($this), 'shared');
    }

    /**
     * Adds the context of the client, merged with that of the call, to a body. It leaves out an
     * empty one.
     *
     * @param array<string, mixed> $body
     * @param array<array-key, mixed> $own The context of the call, which wins
     * @return array<string, mixed>
     * @throws \InvalidArgumentException If the context of the call is a list
     */
    public function addTo(
        #[\SensitiveParameter]
        array $body,
        #[\SensitiveParameter]
        array $own,
    ): array {
        Write::map('context', $own);
        $merged = self::merged($this->shared, $own);

        return $merged === [] ? $body : [...$body, 'context' => (object) $merged];
    }

    private static function copied(#[\SensitiveParameter] mixed $value): mixed
    {
        return match (true) {
            \is_array($value) => array_map(self::copied(...), $value),
            $value instanceof \stdClass
                => (object) array_map(self::copied(...), (array) $value),
            default => $value,
        };
    }

    /**
     * Merges two maps at every depth. Any other value, also a list, replaces the first one.
     *
     * @param array<array-key, mixed> $first
     * @param array<array-key, mixed> $second
     * @return array<array-key, mixed>
     */
    private static function merged(
        #[\SensitiveParameter]
        array $first,
        #[\SensitiveParameter]
        array $second,
    ): array {
        foreach ($second as $name => $value) {
            $before = $first[$name] ?? null;
            $first[$name] = self::isMap($before) && self::isMap($value)
                ? (object) self::merged((array) $before, (array) $value)
                : $value;
        }

        return $first;
    }

    /** An empty array is a list, as in JSON. An empty stdClass is a map. */
    private static function isMap(#[\SensitiveParameter] mixed $value): bool
    {
        return $value instanceof \stdClass || (\is_array($value) && !array_is_list($value));
    }
}
