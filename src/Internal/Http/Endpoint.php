<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

use Permit\Internal\Redactor;
use Permit\Internal\Version;
use Permit\Scope;
use Permit\Secret;

/** @internal One server and the key for it. This is the only place that builds a URL. */
final readonly class Endpoint
{
    /** Without credentials and path, such as "http://localhost:7766", for a message. */
    public string $address;

    public bool $isCloudPdp;

    /** Whether the host is this machine. */
    public bool $isLoopback;

    /** Whether no proxy is used. A proxy would read the key of an http: request. */
    public bool $isDirect;

    public Redactor $redactor;

    /** @param string $url Without a slash at the end */
    private function __construct(
        public string $url,
        #[\SensitiveParameter]
        private Secret $apiKey,
        public bool $isPdp,
    ) {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if ($scheme === '' || $host === '') {
            throw new \InvalidArgumentException('The URL has no scheme or no host.');
        }
        $this->address = "{$scheme}://{$host}" . (isset($parts['port']) ? ":{$parts['port']}" : '');
        $this->isCloudPdp = $isPdp && rtrim($host, '.') === 'cloudpdp.api.permit.io';
        $this->isLoopback = preg_match(
            '/\A(?:localhost|127\.\d{1,3}\.\d{1,3}\.\d{1,3}|\[::1\])\z/',
            $host,
        ) === 1;
        $this->isDirect = $scheme !== 'https' || $this->isLoopback;
        $this->redactor = Redactor::of($apiKey->reveal());
    }

    /**
     * @param string $url A checked URL without a slash at the end
     * @throws \InvalidArgumentException If the URL has no scheme or no host
     */
    public static function api(string $url, #[\SensitiveParameter] Secret $apiKey): self
    {
        return new self($url, $apiKey, isPdp: false);
    }

    /**
     * @param string $url A checked URL without a slash at the end
     * @throws \InvalidArgumentException If the URL has no scheme or no host
     */
    public static function pdp(string $url, #[\SensitiveParameter] Secret $apiKey): self
    {
        return new self($url, $apiKey, isPdp: true);
    }

    /**
     * Checks the keys of the caller, before anything is sent for the call.
     *
     * @throws \InvalidArgumentException If a key can't be sent in a path
     */
    public function check(Call $call): void
    {
        $this->keys($call);
    }

    /**
     * Builds the request of a call.
     *
     * @param Scope|null $scope Used only by a call in the scope of the client
     * @throws \InvalidArgumentException If a key can't be sent in a path, or the scope has no
     *     project or environment
     */
    public function request(Call $call, ?Scope $scope = null): Request
    {
        $keys = $this->keys($call);
        if ($call->inScope) {
            $keys['{proj_id}'] = self::part($call, 'project', $scope?->project);
            $keys['{env_id}'] = self::part($call, 'environment', $scope?->environment);
        }
        $query = $call->query->text();
        $url = $this->url . strtr($call->route->template, $keys)
            . ($query === '' ? '' : "?{$query}");
        $body = $call->body();
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey->reveal(),
            'Accept' => 'application/json',
            'User-Agent' => 'permit-php/' . Version::NUMBER . ' (PHP ' . PHP_VERSION . ')',
            'X-Permit-SDK-Language' => 'php',
            'X-Permit-SDK-Version' => 'php:' . Version::NUMBER,
            ...($body === null ? [] : ['Content-Type' => 'application/json']),
            ...$call->headers(),
        ];

        return new Request(
            $call->route->method,
            $url,
            $headers,
            $body,
            newConnection: !$call->route->reads,
            direct: $this->isDirect,
        );
    }

    /** @return array<string, string> The encoded keys of the caller, by placeholder */
    private function keys(Call $call): array
    {
        $names = $call->route->placeholders();
        if ($call->inScope) {
            $names = array_values(array_diff($names, ['proj_id', 'env_id']));
        }
        $count = \count($call->keys);
        if ($count !== \count($names)) {
            throw new \LogicException(
                "{$count} keys do not fill the path {$call->route->template}",
            );
        }
        $keys = [];
        foreach ($names as $index => $name) {
            $keys["{{$name}}"] = PathKey::encode(
                "{$call->route->operation}: {$name}",
                $call->keys[$index],
                strict: $this->isPdp || $name === 'proj_id' || $name === 'env_id',
            );
        }

        return $keys;
    }

    private static function part(Call $call, string $part, ?string $key): string
    {
        return $key === null
            ? throw new \InvalidArgumentException(
                "{$call->route->operation} needs the {$part}, and neither the API key nor the scope"
                    . ' of this client has one. Use withScope to choose it.',
            )
            : PathKey::encode("{$call->route->operation}: {$part}", $key, strict: true);
    }
}
