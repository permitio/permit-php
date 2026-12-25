<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

use Permit\Internal\Json\Write;
use Permit\Internal\Redactor;
use Permit\Model;
use Permit\ProxyConfigSecret;
use Permit\Secret;

/** @internal One operation to send, with everything that differs from call to call. */
final readonly class Call
{
    private const string WITH_SCHEME = '/\A\s*(?:bearer|basic|token)\s+(\S.*?)\s*\z/is';

    /**
     * @param list<string> $keys
     * @param float $wait Seconds that the server can wait, in addition to the time limit
     * @param array<string, Secret> $headers
     * @param list<Secret> $secrets
     */
    private function __construct(
        public Route $route,
        public bool $inScope,
        public array $keys,
        public Query $query,
        public float $wait = 0.0,
        #[\SensitiveParameter]
        private ?Secret $body = null,
        #[\SensitiveParameter]
        private array $headers = [],
        #[\SensitiveParameter]
        private array $secrets = [],
    ) {}

    /**
     * For a template with {proj_id} and {env_id}: the client fills them.
     *
     * @param string ...$keys The other keys, in the order of the template
     */
    public static function inScope(Route $route, string ...$keys): self
    {
        return new self($route, true, array_values($keys), Query::of([]));
    }

    /**
     * For a template whose keys all come from the caller.
     *
     * @param string ...$keys In the order of the template
     */
    public static function of(Route $route, string ...$keys): self
    {
        return new self($route, false, array_values($keys), Query::of([]));
    }

    /** Sets the query, in place of the one that the call has. */
    public function withQuery(Query $query): self
    {
        return $this->with(query: $query);
    }

    /**
     * Encodes the body now, and keeps every Secret in it for the redactor.
     *
     * @param string $name What a message calls the body
     * @param mixed $body A model, a list or an array of fields
     * @throws \InvalidArgumentException If a value has no form in JSON, or the API can't store it
     */
    public function withBody(string $name, #[\SensitiveParameter] mixed $body): self
    {
        $text = Write::encode($body, $name, anyNumber: $this->route->reads);

        return $this->with(body: new Secret($text))->withSecrets(self::secretsIn($body));
    }

    public function withHeader(string $name, #[\SensitiveParameter] string $value): self
    {
        return $this->with(headers: [...$this->headers, $name => new Secret($value)]);
    }

    /** Sends this token in place of the API key. */
    public function withBearer(#[\SensitiveParameter] Secret $token): self
    {
        return $this
            ->withHeader('Authorization', 'Bearer ' . $token->reveal())
            ->withSecrets([$token->reveal()]);
    }

    /**
     * Keeps credentials that no text may show, also if the server sends them back. For one with a
     * scheme, such as "Bearer x", the part after the scheme is one too.
     *
     * @param list<string> $secrets Those that are no Secret in the body. Blank ones are ignored.
     */
    public function withSecrets(#[\SensitiveParameter] array $secrets): self
    {
        return $this->hiding(self::credentials($secrets));
    }

    /**
     * Keeps values that can hold a credential, but are mostly other text.
     *
     * @param list<string> $values Kept only from 8 characters on, else a "1" would garble an error
     */
    public function withPossibleSecrets(#[\SensitiveParameter] array $values): self
    {
        return $this->hiding(
            array_filter(self::credentials($values), Redactor::isLongEnough(...)),
        );
    }

    /** Adds seconds to the time limit, for a call that waits on the server. */
    public function withWait(float $seconds): self
    {
        return $this->with(wait: $this->wait + $seconds);
    }

    /**
     * Returns the same call of the facts API for the PDP container, which needs no scope.
     *
     * @throws \LogicException If this is no call of the facts API
     */
    public function throughContainer(): self
    {
        return $this->with(route: $this->route->throughContainer(), inScope: false);
    }

    /** Returns the JSON text to send. */
    public function body(): ?string
    {
        return $this->body?->reveal();
    }

    /** @return array<string, string> The headers of this call only */
    public function headers(): array
    {
        return array_map(static fn(Secret $value): string => $value->reveal(), $this->headers);
    }

    /** @return list<string> The credentials that the call sends, apart from the API key */
    public function secrets(): array
    {
        return array_map(static fn(Secret $secret): string => $secret->reveal(), $this->secrets);
    }

    /** @param array<array-key, string> $secrets */
    private function hiding(#[\SensitiveParameter] array $secrets): self
    {
        $added = array_map(
            static fn(#[\SensitiveParameter] string $secret): Secret => new Secret($secret),
            array_values($secrets),
        );

        return $this->with(secrets: [...$this->secrets, ...$added]);
    }

    /**
     * @param array<string, Secret>|null $headers
     * @param list<Secret>|null $secrets
     */
    private function with(
        ?Route $route = null,
        ?bool $inScope = null,
        ?Query $query = null,
        ?float $wait = null,
        #[\SensitiveParameter]
        ?Secret $body = null,
        #[\SensitiveParameter]
        ?array $headers = null,
        #[\SensitiveParameter]
        ?array $secrets = null,
    ): self {
        return new self(
            $route ?? $this->route,
            $inScope ?? $this->inScope,
            $this->keys,
            $query ?? $this->query,
            $wait ?? $this->wait,
            $body ?? $this->body,
            $headers ?? $this->headers,
            $secrets ?? $this->secrets,
        );
    }

    /**
     * @param list<string> $texts
     * @return list<string> Those that are not blank, and the parts after a scheme
     */
    private static function credentials(#[\SensitiveParameter] array $texts): array
    {
        $found = [];
        foreach ($texts as $text) {
            if (trim($text, " \t\r\n\0") !== '') {
                $found[] = $text;
            }
            if (preg_match(self::WITH_SCHEME, $text, $part) === 1) {
                $found[] = $part[1];
            }
        }

        return $found;
    }

    /** @return list<string> The credentials anywhere in a body that was encoded before */
    private static function secretsIn(#[\SensitiveParameter] mixed $body): array
    {
        return match (true) {
            $body instanceof Secret => [$body->reveal()],
            $body instanceof ProxyConfigSecret => $body->secrets(),
            $body instanceof Model => self::secretsIn($body->wire()),
            $body instanceof \stdClass => self::secretsIn((array) $body),
            \is_array($body) => array_merge(
                ...array_map(self::secretsIn(...), array_values($body)),
            ),
            default => [],
        };
    }
}
