<?php

declare(strict_types=1);

namespace Permit;

use Permit\Internal\Json\Same;

/** What every model can do. */
abstract readonly class Model implements \JsonSerializable, \Stringable
{
    /** The properties that a dump and the text form hide. */
    protected const array HIDDEN = [];

    /**
     * Returns the fields with the names of the API. One that is not set has NotSet::Value.
     *
     * @internal
     *
     * @return array<string, mixed>
     */
    abstract public function wire(): array;

    /**
     * Returns whether both have the same class and values. With ==, "1e3" would equal "1000".
     *
     * @param self $other A model of any class
     */
    public function equals(self $other): bool
    {
        return $other::class === static::class && Same::values($this->wire(), $other->wire());
    }

    /**
     * Returns the fields that are set, with the names of the API, for json_encode(). It has
     * personal data, and "[REDACTED]" in place of a credential.
     */
    public function jsonSerialize(): \stdClass
    {
        return (object) array_filter(
            $this->wire(),
            static fn(mixed $value): bool => $value !== NotSet::Value,
        );
    }

    /**
     * Returns what var_dump() and print_r() show: "[REDACTED]" in place of personal data.
     *
     * @return array<array-key, mixed>
     */
    public function __debugInfo(): array
    {
        $shown = [];
        foreach (get_object_vars($this) as $name => $value) {
            if ($value !== NotSet::Value) {
                $hide = $value !== null && \in_array($name, static::HIDDEN, true);
                $shown[$name] = $hide ? '[REDACTED]' : self::shown($value);
            }
        }

        return $shown;
    }

    /** Returns one line for a log, with "[REDACTED]" in place of personal data. */
    public function __toString(): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
            | JSON_PARTIAL_OUTPUT_ON_ERROR;
        $name = substr((string) strrchr(static::class, '\\'), 1);

        return $name . json_encode((object) $this->__debugInfo(), $flags);
    }

    private static function shown(mixed $value): mixed
    {
        return match (true) {
            \is_array($value) => array_map(self::shown(...), $value),
            $value instanceof self => $value->__debugInfo(),
            $value instanceof \DateTimeImmutable => $value->format('Y-m-d\TH:i:s.uP'),
            default => $value,
        };
    }
}
