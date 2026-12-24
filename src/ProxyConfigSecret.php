<?php

declare(strict_types=1);

namespace Permit;

use Permit\Internal\Json\Read;
use Permit\Internal\Json\Same;
use Permit\Internal\Json\Write;

/** The credential that the Permit proxy adds to the requests it sends on. It does not print. */
final readonly class ProxyConfigSecret implements \JsonSerializable, \Stringable
{
    private const string HIDDEN = '[REDACTED]';

    /** @param Secret|array<array-key, Secret> $value */
    private function __construct(private Secret|array $value) {}

    /** Returns a bearer token. */
    public static function bearer(#[\SensitiveParameter] string $token): self
    {
        return new self(new Secret($token));
    }

    /**
     * Returns the name of a user and a password.
     *
     * @throws \InvalidArgumentException If the name has a colon
     */
    public static function basic(string $user, #[\SensitiveParameter] string $password): self
    {
        if (str_contains($user, ':')) {
            throw new \InvalidArgumentException(
                'user has a colon, which would start the password.',
            );
        }

        return new self(new Secret("{$user}:{$password}"));
    }

    /**
     * Returns headers that hold the credential.
     *
     * @param array<array-key, string> $headers The values by the names of the headers
     * @throws \InvalidArgumentException If a header has no name, or its value is no text
     */
    public static function headers(#[\SensitiveParameter] array $headers): self
    {
        Write::map('headers', $headers);
        $values = [];
        foreach ($headers as $name => $value) {
            if (!\is_string($value)) {
                $type = get_debug_type($value);
                throw new \InvalidArgumentException(
                    "headers has a value of the type {$type}. Each value has to be a text.",
                );
            }
            $values[$name] = new Secret($value);
        }

        return new self($values);
    }

    /** @internal */
    public static function read(#[\SensitiveParameter] mixed $value, string $path): self
    {
        return match (true) {
            \is_string($value) => new self(new Secret($value)),
            $value instanceof \stdClass => new self(Read::mapOf(Read::secret(...))($value, $path)),
            default => throw Read::isNot('a text or an object', $path),
        };
    }

    /**
     * Returns the credential as it is sent.
     *
     * @internal
     *
     * @return Secret|array<array-key, Secret>
     */
    public function wire(): Secret|array
    {
        return $this->value;
    }

    /**
     * Returns every text that must not show. A text with a colon can be a user and a password,
     * which basic authentication sends in Base64.
     *
     * @internal
     *
     * @return list<string>
     */
    public function secrets(): array
    {
        if (\is_array($this->value)) {
            return array_map(
                static fn(Secret $secret): string => $secret->reveal(),
                array_values($this->value),
            );
        }
        $text = $this->value->reveal();
        $password = strstr($text, ':');

        return $password === false ? [$text] : [$text, substr($password, 1), base64_encode($text)];
    }

    /** Returns whether both hold the same credential. */
    public function equals(#[\SensitiveParameter] self $other): bool
    {
        return Same::values($this->value, $other->value);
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

    /** @throws \LogicException Always */
    public function __serialize(): never
    {
        throw new \LogicException(
            'A ProxyConfigSecret cannot be serialized. Store the credential itself.',
        );
    }

    /**
     * @param array<array-key, mixed> $data
     * @throws \LogicException Always
     */
    public function __unserialize(array $data): never
    {
        throw new \LogicException('A ProxyConfigSecret cannot be unserialized.');
    }
}
