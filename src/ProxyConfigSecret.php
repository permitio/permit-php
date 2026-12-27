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
     * @param string $token The token alone, without the word `Bearer`
     * @throws \InvalidArgumentException If the token is blank
     */
    public static function bearer(#[\SensitiveParameter] string $token): self
    {
        return self::isBlank($token)
            ? throw self::missing('token is blank')
            : new self(new Secret($token), AuthMechanism::Bearer);
    }

    /**
     * Returns the name of a user and a password. One of the two can be empty.
     *
     * @param string $user The name, which cannot have a colon
     * @param string $password The password, which can have colons
     * @throws \InvalidArgumentException If the name has a colon, or both are blank
     */
    public static function basic(string $user, #[\SensitiveParameter] string $password): self
    {
        if (str_contains($user, ':')) {
            throw new \InvalidArgumentException(
                'user has a colon, which would start the password.',
            );
        }
        if (self::isBlank($user) && self::isBlank($password)) {
            throw self::missing('user and password are blank');
        }

        return new self(new Secret("{$user}:{$password}"), AuthMechanism::Basic);
    }

    /**
     * Returns headers that hold the credential.
     *
     * @param array<array-key, string> $headers The values by the names of the headers
     * @throws \InvalidArgumentException If there is no header, one has no name, or its value is
     *     blank or no text
     */
    public static function headers(#[\SensitiveParameter] array $headers): self
    {
        if ($headers === []) {
            throw self::missing('headers is empty');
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
            if (self::isBlank($value)) {
                throw self::missing('A value of headers is blank');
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
     * Returns the credential as it is sent. One that was read can be blank, and is not sent again.
     *
     * @internal
     *
     * @return Secret|array<array-key, Secret>
     * @throws \InvalidArgumentException If it is blank
     */
    public function wire(): Secret|array
    {
        // A text can be a user and a password, with the first colon between them.
        $blank = $this->value instanceof Secret
            ? self::isBlank(implode('', explode(':', $this->value->reveal(), 2)))
            : $this->value === []
                || array_filter($this->revealHeaders() ?? [], self::isBlank(...)) !== [];

        return $blank ? throw self::missing('secret has a blank credential') : $this->value;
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

    /**
     * Returns whether both hold the same credential.
     *
     * @param self $other The credential to compare with
     */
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

    /**
     * Refuses to write the credential into serialized data.
     *
     * @throws \LogicException Always
     */
    public function __serialize(): never
    {
        throw new \LogicException(
            'A ProxyConfigSecret cannot be serialized. Store the credential itself.',
        );
    }

    /**
     * Refuses to read a credential from serialized data.
     *
     * @param array<array-key, mixed> $data Not used
     * @throws \LogicException Always
     */
    public function __unserialize(array $data): never
    {
        throw new \LogicException('A ProxyConfigSecret cannot be unserialized.');
    }

    /** Returns whether a text has nothing but spaces. One that is not valid UTF-8 has more. */
    private static function isBlank(#[\SensitiveParameter] string $text): bool
    {
        return preg_match('/\A\s*+\z/u', $text) === 1;
    }

    private static function missing(string $problem): \InvalidArgumentException
    {
        return new \InvalidArgumentException(
            "{$problem}. For a proxy config without a credential, clear secret and authMechanism"
                . ' with null.',
        );
    }
}
