<?php

declare(strict_types=1);

namespace Permit;

/** A credential that does not show when it is printed, dumped, exported or encoded. */
final readonly class Secret implements \JsonSerializable, \Stringable
{
    private const string HIDDEN = '[REDACTED]';

    private \SensitiveParameterValue $value;

    /** @param string $value The credential itself, as {@see Secret::reveal()} returns it */
    public function __construct(#[\SensitiveParameter] string $value)
    {
        $this->value = new \SensitiveParameterValue($value);
    }

    /** Returns the credential. Don't log it. */
    public function reveal(): string
    {
        /** @var string $value */
        $value = $this->value->getValue();

        return $value;
    }

    /**
     * Returns whether both hold the same credential. With ==, "1e3" can equal "1000".
     *
     * @param self $other The credential to compare with
     */
    public function equals(#[\SensitiveParameter] self $other): bool
    {
        return hash_equals($this->reveal(), $other->reveal());
    }

    /** Returns "[REDACTED]". */
    public function __toString(): string
    {
        return self::HIDDEN;
    }

    /** Returns "[REDACTED]". */
    public function jsonSerialize(): string
    {
        return self::HIDDEN;
    }

    /**
     * Returns what var_dump() and print_r() show.
     *
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['value' => self::HIDDEN];
    }

    /**
     * Refuses to write the credential into serialized data.
     *
     * @throws \LogicException Always
     */
    public function __serialize(): never
    {
        throw new \LogicException('A Secret cannot be serialized. Store the text itself.');
    }

    /**
     * Refuses to read a credential from serialized data.
     *
     * @param array<array-key, mixed> $data Not used
     * @throws \LogicException Always
     */
    public function __unserialize(array $data): never
    {
        throw new \LogicException('A Secret cannot be unserialized.');
    }
}
