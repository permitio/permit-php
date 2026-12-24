<?php

declare(strict_types=1);

namespace Permit\Internal\Json;

use Permit\NotSet;

/**
 * The fields of one object of a reply. It ignores those that nobody asks for.
 *
 * @internal
 */
final readonly class Fields
{
    /** @var array<array-key, mixed> */
    private array $values;

    public function __construct(#[\SensitiveParameter] \stdClass $object, private string $path)
    {
        $this->values = (array) $object;
    }

    /**
     * Returns a field that must be there and must not be null.
     *
     * @template T
     * @param callable(mixed, string): T $read
     * @return T
     */
    public function required(string $name, callable $read): mixed
    {
        return $this->nullable($name, $read) ?? throw $this->broken($name, 'is null');
    }

    /**
     * Returns a field that must be there and can be null.
     *
     * @template T
     * @param callable(mixed, string): T $read
     * @return T|null
     */
    public function nullable(string $name, callable $read): mixed
    {
        return \array_key_exists($name, $this->values)
            ? $this->optional($name, $read)
            : throw $this->broken($name, 'is missing');
    }

    /**
     * Returns a field, or null if it is missing or null.
     *
     * @template T
     * @param callable(mixed, string): T $read
     * @return T|null
     */
    public function optional(string $name, callable $read): mixed
    {
        $value = $this->values[$name] ?? null;

        return $value === null ? null : $read($value, "{$this->path}.{$name}");
    }

    /**
     * Returns a field, null if it is null, or NotSet::Value if it is missing.
     *
     * @template T
     * @param callable(mixed, string): T $read
     * @return T|NotSet|null
     */
    public function orNotSet(string $name, callable $read): mixed
    {
        return \array_key_exists($name, $this->values)
            ? $this->optional($name, $read)
            : NotSet::Value;
    }

    /**
     * Returns every field by its name. PHP turns a name such as "12" into the integer 12.
     *
     * @return array<array-key, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }

    private function broken(string $name, string $problem): InvalidReply
    {
        return InvalidReply::at("{$this->path}.{$name}", $problem);
    }
}
