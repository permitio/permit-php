<?php

declare(strict_types=1);

namespace Permit;

use Permit\Internal\Json\Read;
use Permit\Internal\Json\Same;
use Permit\Internal\Json\Write;
use Permit\Model\AuthMechanism;

/** The credential that the Permit proxy adds to the requests it sends on. It does not print. */
final readonly class ProxyConfigSecret implements \JsonSerializable, \Stringable
{
    private const string HIDDEN = '[REDACTED]';

    /** The API gives this in place of a credential, and keeps the stored one if it gets this. */
    private const string MASK = '********';

    /** @param Secret|array<array-key, Secret> $value */
    private function __construct(
        #[\SensitiveParameter]
        private Secret|array $value,
        private ?AuthMechanism $mechanism,
    ) {}

    /**
     * Returns a bearer token.
     *
     * @throws \InvalidArgumentException If the token is empty
     */
    public static function bearer(#[\SensitiveParameter] string $token): self
    {
        return $token === ''
            ? throw self::isEmpty('token is')
            : new self(new Secret($token), AuthMechanism::Bearer);
    }

    /**
     * Returns the name of a user and a password. One of the two can be empty.
     *
     * @throws \InvalidArgumentException If the name has a colon, or both are empty
     */
    public static function basic(string $user, #[\SensitiveParameter] string $password): self
    {
        if (str_contains($user, ':')) {
            throw new \InvalidArgumentException(
                'user has a colon, which would start the password.',
            );
        }
        if ($user === '' && $password === '') {
            throw self::isEmpty('user and password are');
        }

        return new self(new Secret("{$user}:{$password}"), AuthMechanism::Basic);
    }

    /**
     * Returns headers that hold the credential.
     *
     * @param array<array-key, string> $headers The values by the names of the headers
     * @throws \InvalidArgumentException If there is no header, one has no name, or its value is
     *     empty or no text
     */
    public static function headers(#[\SensitiveParameter] array $headers): self
    {
        if ($headers === []) {
            throw self::isEmpty('headers is');
        }
        Write::map('headers', $headers);
        $values = [];
        foreach ($headers as $name => $value) {
            if (!\is_string($value)) {
                $type = get_debug_type($value);
                throw new \InvalidArgumentException(
                    "headers has a value of the type {$type}. Each value has to be a text.",
                );
            }
            if ($value === '') {
                throw self::isEmpty('A value of headers is');
            }
            $values[$name] = new Secret($value);
        }

        return new self($values, AuthMechanism::Headers);
    }

    /** @internal */
    public static function read(#[\SensitiveParameter] mixed $value, string $path): self
    {
        return match (true) {
            \is_string($value) => new self(new Secret($value), null),
            $value instanceof \stdClass => new self(
                Read::mapOf(Read::secret(...))($value, $path),
                AuthMechanism::Headers,
            ),
            default => throw Read::isNot('a text or an object', $path),
        };
    }

    /**
     * Returns the auth mechanism that the credential needs, or null if nothing says it. A text that
     * the API returned can be a token, or a user and a password.
     */
    public function mechanism(): ?AuthMechanism
    {
        $masked = $this->value instanceof Secret && $this->value->reveal() === self::MASK;

        return $masked ? null : $this->mechanism;
    }

    /**
     * Returns the token, or the name of the user and the password with a colon between them, or
     * null if the credential is in headers. Do not log it.
     */
    public function revealText(): ?string
    {
        return $this->value instanceof Secret ? $this->value->reveal() : null;
    }

    /**
     * Returns the headers by name, or null if the credential is a text. Do not log them.
     *
     * @return array<array-key, string>|null
     */
    public function revealHeaders(): ?array
    {
        return \is_array($this->value)
            ? array_map(static fn(Secret $secret): string => $secret->reveal(), $this->value)
            : null;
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
        $text = $this->revealText();
        if ($text === null) {
            return array_values($this->revealHeaders() ?? []);
        }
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

    private static function isEmpty(string $what): \InvalidArgumentException
    {
        return new \InvalidArgumentException(
            "{$what} empty. For a proxy config without a credential, clear secret and"
                . ' authMechanism with null.',
        );
    }
}
