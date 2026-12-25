<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\ClientOptions;
use Permit\Internal\Http\Endpoint;
use Permit\Internal\Json\Write;

/** @internal The checked settings of a client. */
final readonly class Config
{
    /** The most seconds of a call. A longer limit counts as this one. */
    public const float LONGEST = 365 * 86_400.0;

    private const string API_URL = 'https://api.permit.io';
    private const string PDP_URL = 'http://localhost:7766';

    /** One or more names or numbers, or an IPv6 address, and then a port and a path. */
    private const string URL = '~\Ahttps?://(?:[a-z0-9_.-]+|\[[0-9a-f:.]+\])(?::(\d{1,5}))?'
        . '((?:/(?:[a-z0-9._\~!$&\'()*+,;=:@-]|%[0-9a-f]{2})+)*)\z~i';

    /** @param bool $otherScope Whether the scope is not the one of the first client */
    private function __construct(
        public ClientOptions $options,
        public Context $context,
        public Endpoint $api,
        public Endpoint $pdp,
        public float $apiTimeout,
        public float $pdpTimeout,
        public bool $otherScope = false,
    ) {}

    /**
     * Checks the settings. One in code comes before the environment variable, and an empty variable
     * counts as not set.
     *
     * @param \Closure(string): (string|false) $variable Returns an environment variable
     * @throws \InvalidArgumentException If there is no API key, or a setting is not valid
     */
    public static function of(
        #[\SensitiveParameter]
        ?string $apiKey,
        #[\SensitiveParameter]
        ?string $pdpUrl,
        #[\SensitiveParameter]
        ?string $apiUrl,
        #[\SensitiveParameter]
        ClientOptions $options,
        #[\SensitiveParameter]
        \Closure $variable,
    ): self {
        [$name, $key] = self::setting('apiKey', $apiKey, 'PERMIT_API_KEY', $variable);
        $key = $key === null
            ? throw new \InvalidArgumentException(
                'There is no API key. Pass apiKey, or set PERMIT_API_KEY.',
            )
            : Arguments::token($name, $key);
        [$name, $url] = self::setting('apiUrl', $apiUrl, 'PERMIT_API_URL', $variable);
        $api = Endpoint::api(self::url($name, $url ?? self::API_URL), $key);
        [$name, $url] = self::setting('pdpUrl', $pdpUrl, 'PERMIT_PDP_URL', $variable);
        $pdp = Endpoint::pdp(self::url($name, $url ?? self::PDP_URL), $key);
        self::check($options);
        $timeout = self::seconds('timeout', $options->timeout);

        return new self(
            $options,
            new Context($options->context),
            $api,
            $pdp,
            $options->apiTimeout === null
                ? $timeout
                : self::seconds('apiTimeout', $options->apiTimeout),
            $options->pdpTimeout === null
                ? $timeout
                : self::seconds('pdpTimeout', $options->pdpTimeout),
        );
    }

    /**
     * Returns the same settings with one time limit for all calls.
     *
     * @throws \InvalidArgumentException If it is not a finite number above 0
     */
    public function withTimeout(float $seconds): self
    {
        $limit = self::seconds('seconds', $seconds);

        return new self(
            $this->options,
            $this->context,
            $this->api,
            $this->pdp,
            $limit,
            $limit,
            $this->otherScope,
        );
    }

    /** Returns the same settings for a client whose scope the PDP can't know. */
    public function forOtherScope(): self
    {
        return new self(
            $this->options,
            $this->context,
            $this->api,
            $this->pdp,
            $this->apiTimeout,
            $this->pdpTimeout,
            otherScope: true,
        );
    }

    /** @return array<string, string|float> What a dump of the client can show */
    public function shown(): array
    {
        return [
            'apiUrl' => $this->api->redactor->clean($this->api->url),
            'pdpUrl' => $this->pdp->redactor->clean($this->pdp->url),
            'apiTimeout' => $this->apiTimeout,
            'pdpTimeout' => $this->pdpTimeout,
        ];
    }

    /** @return list<string> What the application should know about valid settings */
    public function warnings(): array
    {
        $warnings = [];
        if (str_starts_with($this->api->address, 'http:') && !$this->api->isLoopback) {
            $address = $this->api->redactor->clean($this->api->address);
            $warnings[]
                = "The API URL {$address} uses http, so the API key is sent without encryption.";
        }
        if ($this->options->factsViaPdp && $this->pdp->isCloudPdp) {
            $warnings[] = 'Facts go through the PDP, and the cloud PDP does not serve them. Use the'
                . ' URL of a PDP container.';
        }

        return $warnings;
    }

    /**
     * @param \Closure(string): (string|false) $variable
     * @return array{string, string|null} The name for a message, and the value
     */
    private static function setting(
        string $name,
        #[\SensitiveParameter]
        ?string $value,
        string $variableName,
        #[\SensitiveParameter]
        \Closure $variable,
    ): array {
        if ($value !== null) {
            return [$name, $value];
        }
        $value = $variable($variableName);

        return [$variableName, $value === false || $value === '' ? null : $value];
    }

    /** Returns the URL without slashes at the end. The message doesn't quote it. */
    private static function url(string $name, #[\SensitiveParameter] string $url): string
    {
        $url = rtrim($url, '/');
        $valid = preg_match(self::URL, $url, $part) === 1
            && ($part[1] === '' || ((int) $part[1] >= 1 && (int) $part[1] <= 65_535))
            && array_intersect(['.', '..'], explode('/', rawurldecode($part[2]))) === [];

        return $valid
            ? $url
            : throw new \InvalidArgumentException(
                "{$name} is not a URL that this client can use. It needs http or https and a host."
                    . ' It can have a port and a path, and no user, password, query, fragment or'
                    . ' space.',
            );
    }

    private static function check(#[\SensitiveParameter] ClientOptions $options): void
    {
        if ($options->scope !== null && $options->scope->project === null) {
            throw new \InvalidArgumentException('scope has no project.');
        }
        if ($options->waitForSync !== null && !$options->factsViaPdp) {
            throw new \InvalidArgumentException(
                'waitForSync needs factsViaPdp, because only the PDP container waits.',
            );
        }
        if ($options->defaultTenant !== null) {
            Arguments::text('defaultTenant', $options->defaultTenant);
        }
        $caFile = $options->caFile;
        if ($caFile !== null && !(is_file($caFile) && is_readable($caFile))) {
            throw new \InvalidArgumentException('caFile is not a file that this process can read.');
        }
        Write::encode(Write::map('context', $options->context), 'context', anyNumber: true);
    }

    private static function seconds(string $name, float $seconds): float
    {
        return is_finite($seconds) && $seconds > 0.0
            ? min($seconds, self::LONGEST)
            : throw new \InvalidArgumentException("{$name} is not a finite number above 0.");
    }
}
