<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Exception\ValidationException;
use Permit\Internal\Arguments;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Internal\Json\Write;
use Permit\Model\AuthMechanism;
use Permit\Model\MappingRule;
use Permit\Model\MappingRuleUpdate;
use Permit\Model\ProxyConfigCreate;
use Permit\Model\ProxyConfigRead;
use Permit\Model\ProxyConfigUpdate;
use Permit\NotSet;
use Permit\Page;
use Permit\Paged;
use Permit\ProxyConfigSecret;
use Permit\Secret;

/**
 * The proxy configs of an environment. A proxy config has the credential that the Permit proxy adds
 * to the requests it sends on to a backend service, and the rules that map a request to a resource
 * and an action.
 *
 * The credential is a value that does not print. If the API key of the client cannot change proxy
 * configs, the API gives the text `********` in place of the credential.
 */
final readonly class ProxyConfigsService
{
    private const string PROXY_CONFIGS = '/v2/facts/{proj_id}/{env_id}/proxy_configs';
    private const string PROXY_CONFIG = self::PROXY_CONFIGS . '/{proxy_config_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the proxy configs.
     *
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many proxy configs a page has, up to 100. Null leaves it to the
     *     API, which then gives 30.
     * @return Page<ProxyConfigRead>
     * @throws PermitException If the call fails
     */
    public function list(int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(self::listing(), ProxyConfigRead::read(...), $page, $perPage);
    }

    /**
     * Returns all proxy configs. Only reading them sends requests, one for each page.
     *
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many proxy configs a request reads. Null and any number above
     *     100 mean 100.
     * @return Paged<ProxyConfigRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(self::listing(), ProxyConfigRead::read(...), $page, $perPage);
    }

    /**
     * Reads a proxy config.
     *
     * @param string $proxyConfig The key or ID of the proxy config
     * @throws NotFoundException If there is no such proxy config
     * @throws PermitException If the call fails
     */
    public function get(string $proxyConfig): ProxyConfigRead
    {
        $call = Call::inScope(Route::get('get_proxy_config', self::PROXY_CONFIG), $proxyConfig);

        return $this->api->call($call, ProxyConfigRead::read(...));
    }

    /**
     * Creates a proxy config. The secret also gives it the auth mechanism if $authMechanism is
     * left out. For a proxy config without a credential, clear both.
     *
     * The API also creates the resources, actions and attributes that the mapping rules name and
     * the environment does not have. {@see ProxyConfigsService::update()} does not.
     *
     * @param ProxyConfigCreate $proxyConfig The new proxy config
     * @return ProxyConfigRead The proxy config that was created
     * @throws \InvalidArgumentException If the secret needs another auth mechanism than the one
     *     that is set, or was read from a proxy config and is blank, or a mapping rule is no
     *     {@see MappingRule}. Also if the auth mechanism is left out, and the secret is a text with
     *     a colon that was read from a proxy config.
     * @throws ConflictException If the key is taken
     * @throws ForbiddenException If the API key may not do this, or a policy guard protects the
     *     environment
     * @throws ValidationException If the API does not accept a value
     * @throws PermitException If the call fails
     */
    public function create(ProxyConfigCreate $proxyConfig): ProxyConfigRead
    {
        self::requireMechanism($proxyConfig);
        $route = Route::post('create_proxy_config', self::PROXY_CONFIGS);
        $call = self::withConfig(Call::inScope($route), 'proxyConfig', $proxyConfig);

        return $this->api->call($call, ProxyConfigRead::read(...));
    }

    /**
     * Changes the fields of a proxy config that are set in the update. A new secret also changes
     * the auth mechanism to its own. To remove the credential, clear both.
     *
     * A mapping rule replaces the rule with the same URL and HTTP method, or is added if there is
     * none. A rule with $shouldDelete removes that rule. The proxy config keeps its other rules. If
     * it has several rules with the same URL and HTTP method, such as for different headers, an
     * update with any mapping rule keeps only the last of them.
     *
     * @param string $proxyConfig The key or ID of the proxy config
     * @param ProxyConfigUpdate $update The changes
     * @return ProxyConfigRead The proxy config after the change
     * @throws \InvalidArgumentException If the secret needs another auth mechanism than the one
     *     that is set, or was read from a proxy config and is blank, or a mapping rule is no
     *     {@see MappingRuleUpdate}
     * @throws NotFoundException If there is no such proxy config
     * @throws ForbiddenException If the API key may not do this, or a policy guard protects the
     *     environment
     * @throws ValidationException If the API does not accept a value
     * @throws PermitException If the call fails
     */
    public function update(string $proxyConfig, ProxyConfigUpdate $update): ProxyConfigRead
    {
        $route = Route::patch('update_proxy_config', self::PROXY_CONFIG);
        $call = self::withConfig(Call::inScope($route, $proxyConfig), 'update', $update);

        return $this->api->call($call, ProxyConfigRead::read(...));
    }

    /**
     * Deletes a proxy config.
     *
     * @param string $proxyConfig The key or ID of the proxy config
     * @throws NotFoundException If there is no such proxy config, unless an earlier attempt of this
     *     call may have deleted it
     * @throws ForbiddenException If the API key may not do this, or a policy guard protects the
     *     environment
     * @throws PermitException If the call fails
     */
    public function delete(string $proxyConfig): void
    {
        $route = Route::delete('delete_proxy_config', self::PROXY_CONFIG);
        $this->api->run(Call::inScope($route, $proxyConfig));
    }

    private static function listing(): Call
    {
        return Call::inScope(Route::get('list_proxy_configs', self::PROXY_CONFIGS));
    }

    /**
     * Adds the body with the auth mechanism of its secret. The headers that the mapping rules
     * compare can hold a credential too.
     */
    private static function withConfig(
        Call $call,
        string $name,
        ProxyConfigCreate|ProxyConfigUpdate $config,
    ): Call {
        $fields = Write::named($config, $name);
        $mechanism = self::mechanism($config->authMechanism, $config->secret);
        if ($mechanism !== NotSet::Value) {
            $fields->auth_mechanism = $mechanism;
        }
        $class = $config instanceof ProxyConfigCreate
            ? MappingRule::class
            : MappingRuleUpdate::class;
        $rules = \is_array($config->mappingRules) ? $config->mappingRules : [];
        $headers = [];
        foreach (Arguments::models('mappingRules', $class, $rules) as $rule) {
            if (\is_array($rule->headers)) {
                // Without the names, because several rules can have a header with the same name.
                $texts = array_values(array_filter($rule->headers, \is_string(...)));
                $headers = [...$headers, ...$texts];
            }
        }

        return $call->withBody($name, $fields)->withPossibleSecrets($headers);
    }

    /**
     * Returns the auth mechanism to send. One that this version does not know is sent as it is.
     *
     * @throws \InvalidArgumentException If the secret needs another one
     */
    private static function mechanism(
        AuthMechanism|string|NotSet|null $given,
        #[\SensitiveParameter]
        ProxyConfigSecret|NotSet|null $secret,
    ): AuthMechanism|string|NotSet|null {
        $needed = $secret instanceof ProxyConfigSecret ? $secret->mechanism() : null;
        if ($needed === null) {
            return $given;
        }
        if ($given === NotSet::Value) {
            return $needed;
        }
        $known = \is_string($given) ? AuthMechanism::tryFrom($given) : $given;
        if ($given === null || ($known !== null && $known !== $needed)) {
            throw new \InvalidArgumentException(
                "The secret needs the auth mechanism {$needed->value}. Leave out authMechanism, or"
                    . ' give another secret.',
            );
        }

        return $given;
    }

    /**
     * Refuses a text that was read and can be a password, because the API takes every text without
     * an auth mechanism for a token.
     *
     * @throws \InvalidArgumentException If nothing says the auth mechanism
     */
    private static function requireMechanism(ProxyConfigCreate $config): void
    {
        $secret = $config->secret;
        if (
            $config->authMechanism !== NotSet::Value
            || !$secret instanceof ProxyConfigSecret
            || $secret->mechanism() !== null
        ) {
            return;
        }
        $text = $secret->wire();
        if ($text instanceof Secret && str_contains($text->reveal(), ':')) {
            throw new \InvalidArgumentException(
                'The secret was read from a proxy config, and can be a token, or a user and a'
                    . ' password. Set the authMechanism of that proxy config too.',
            );
        }
    }
}
