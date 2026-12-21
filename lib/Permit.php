<?php

declare(strict_types=1);

namespace OpenAPI\Client;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\RequestOptions;
use InvalidArgumentException;
use JsonException;
use OpenAPI\Client\Api\PDP\AuthorizationAPIApi;
use OpenAPI\Client\Model\PDP\Query;
use OpenAPI\Client\Model\PDP\ResourceV1;
use RuntimeException;
use SensitiveParameter;
use UnexpectedValueException;

/** Checks permissions against a Permit policy decision point (PDP). */
final readonly class Permit
{
    private ClientInterface $client;
    private AuthorizationAPIApi $authorization;

    public function __construct(
        #[SensitiveParameter]
        string $token,
        string $pdpUrl = 'https://cloudpdp.api.permit.io',
        ?ClientInterface $client = null,
    ) {
        if ($token === '' || preg_match('/[[:space:][:cntrl:]]/', $token)) {
            throw new InvalidArgumentException('Provide a nonempty Permit API key without spaces.');
        }

        $uri = new Uri($pdpUrl);
        $loopback = in_array($uri->getHost(), ['localhost', '127.0.0.1', '[::1]'], true);
        if (
            $uri->getHost() === ''
            || ($uri->getScheme() !== 'https' && !($loopback && $uri->getScheme() === 'http'))
            || $uri->getUserInfo() !== ''
            || $uri->getQuery() !== ''
            || $uri->getFragment() !== ''
        ) {
            throw new InvalidArgumentException(
                'Use HTTPS or loopback HTTP. Omit credentials, query and fragment.',
            );
        }

        $this->client = $client ?? new Client();
        $config = new Configuration();
        $config->setHost(rtrim((string) $uri, '/'));
        $config->setAccessToken($token);
        $this->authorization = new AuthorizationAPIApi($this->client, $config);
    }

    /**
     * Check a user key, action and resource type in a tenant.
     *
     * @throws InvalidArgumentException for empty identifiers
     * @throws RuntimeException if the PDP cannot provide a valid decision
     */
    public function check(
        string $user,
        string $action,
        string $resource,
        string $tenant = 'default',
    ): bool {
        foreach ([$user, $action, $resource, $tenant] as $identifier) {
            if (!mb_check_encoding($identifier, 'UTF-8')) {
                throw new InvalidArgumentException('Permission check inputs must be valid UTF-8.');
            }
            if (trim($identifier) === '') {
                throw new InvalidArgumentException(
                    'User, action, resource type and tenant must all be nonempty.',
                );
            }
        }

        $query = new Query([
            'user' => ['key' => $user],
            'action' => $action,
            'resource' => new ResourceV1(['type' => $resource, 'tenant' => $tenant]),
        ]);
        try {
            $request = $this->authorization->isAllowedAllowedPostRequest($query, null, 'php');
            $response = $this->client->send($request, [
                RequestOptions::ALLOW_REDIRECTS => false,
                RequestOptions::HTTP_ERRORS => false,
                RequestOptions::CONNECT_TIMEOUT => 2,
                RequestOptions::TIMEOUT => 5,
            ]);
        } catch (GuzzleException) {
            throw new RuntimeException('Could not reach the policy decision point.');
        }
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException('The PDP returned HTTP ' . $response->getStatusCode() . '.');
        }

        // Validate the wire value before any PHP type coercion.
        try {
            $body = (string) $response->getBody();
            $decision = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new UnexpectedValueException('The PDP returned invalid JSON.');
        }
        if (!is_array($decision) || !is_bool($decision['allow'] ?? null)) {
            throw new UnexpectedValueException('The PDP response must include a boolean allow.');
        }

        return $decision['allow'];
    }
}
