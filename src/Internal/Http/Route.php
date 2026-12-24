<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/** @internal An operation of the API, and what can be done with its requests. */
final readonly class Route
{
    private const string TEMPLATE = '~\A(?:/(?:[A-Za-z0-9_.-]+|\{[a-z0-9_]+\}))+\z~';
    private const string API_FACTS = '/v2/facts/{proj_id}/{env_id}/';
    private const string CONTAINER_FACTS = '/facts/';

    /**
     * @param string $operation The name that errors show, such as "get_user"
     * @param string $template The path, with a placeholder such as {user_id} for each key
     * @param bool $reads Whether it changes nothing, and so can use an open connection
     * @param bool $containerOnly Whether the PDP container serves it, and the cloud PDP doesn't
     * @param bool $waits Whether the container can hold the reply until it has the change
     */
    private function __construct(
        public string $operation,
        public string $method,
        public string $template,
        public Resend $resend,
        public bool $reads = false,
        public bool $containerOnly = false,
        public bool $waits = false,
    ) {
        if (preg_match(self::TEMPLATE, $template) !== 1) {
            throw new \LogicException("{$operation} has no valid path template.");
        }
    }

    public static function get(string $operation, string $template): self
    {
        return new self($operation, 'GET', $template, Resend::IfFailed, reads: true);
    }

    public static function post(
        string $operation,
        string $template,
        Resend $resend = Resend::IfRefused,
    ): self {
        return new self($operation, 'POST', $template, $resend);
    }

    public static function put(
        string $operation,
        string $template,
        Resend $resend = Resend::IfFailed,
    ): self {
        return new self($operation, 'PUT', $template, $resend);
    }

    public static function patch(string $operation, string $template): self
    {
        return new self($operation, 'PATCH', $template, Resend::IfRefused);
    }

    public static function delete(string $operation, string $template): self
    {
        return new self($operation, 'DELETE', $template, Resend::IfFailed);
    }

    /** A POST that changes nothing, such as a permission check. */
    public static function decision(string $operation, string $template): self
    {
        return new self($operation, 'POST', $template, Resend::IfFailed, reads: true);
    }

    /** Marks a call that the cloud PDP doesn't serve. */
    public function onlyInContainer(): self
    {
        return $this->with(containerOnly: true);
    }

    /** Marks a change that the PDP container can wait for before it replies. */
    public function thatWaits(): self
    {
        return $this->with(waits: true);
    }

    public function withResend(Resend $resend): self
    {
        return $this->with(resend: $resend);
    }

    /**
     * Returns the route of the PDP container for the same operation. The container acts on the
     * environment of its own API key, so the path has no project and no environment.
     *
     * @throws \LogicException If this is no route of the facts API
     */
    public function throughContainer(): self
    {
        if (!str_starts_with($this->template, self::API_FACTS)) {
            throw new \LogicException("{$this->operation} is not a call of the facts API.");
        }
        $path = substr($this->template, \strlen(self::API_FACTS));

        return $this->with(template: self::CONTAINER_FACTS . $path, containerOnly: true);
    }

    /** @return list<string> The names of the placeholders, in their order */
    public function placeholders(): array
    {
        preg_match_all('/\{([a-z0-9_]+)\}/', $this->template, $found);

        return $found[1];
    }

    private function with(
        ?string $template = null,
        ?Resend $resend = null,
        ?bool $containerOnly = null,
        ?bool $waits = null,
    ): self {
        return new self(
            $this->operation,
            $this->method,
            $template ?? $this->template,
            $resend ?? $this->resend,
            $this->reads,
            $containerOnly ?? $this->containerOnly,
            $waits ?? $this->waits,
        );
    }
}
