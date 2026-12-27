<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\CheckUser;
use Permit\Exception\ApiException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Exception\ValidationException;
use Permit\Model\AuthMechanism;
use Permit\Model\MappingRule;
use Permit\Model\MappingRuleHttpMethod;
use Permit\Model\MappingRuleUpdate;
use Permit\Model\ProxyConfigCreate;
use Permit\Model\ProxyConfigRead;
use Permit\Model\ProxyConfigUpdate;
use Permit\NotSet;
use Permit\Permit;
use Permit\ProxyConfigSecret;
use Permit\Secret;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ProxyConfigsServiceTest extends ServiceTestCase
{
    private const string CONFIGS = '/v2/facts/p/e/proxy_configs';
    private const string CONFIG = '{"id":"%s","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","key":"stripe","name":"Stripe","auth_mechanism":%s,"secret":%s,'
        . '"created_at":"2026-01-01T00:00:00Z","updated_at":"2026-01-01T00:00:00Z"}';

    /** No text of the SDK can have it by chance, and it does not look like a credential. */
    private const string HIDDEN = 'opaque-value';

    /** @return iterable<string, array{ProxyConfigSecret, AuthMechanism, string}> */
    public static function secrets(): iterable
    {
        yield 'a token' => [
            ProxyConfigSecret::bearer(self::HIDDEN),
            AuthMechanism::Bearer,
            '"opaque-value"',
        ];
        yield 'a token with a colon' => [
            ProxyConfigSecret::bearer('a:' . self::HIDDEN),
            AuthMechanism::Bearer,
            '"a:opaque-value"',
        ];
        yield 'a user and a password' => [
            ProxyConfigSecret::basic('ann', self::HIDDEN),
            AuthMechanism::Basic,
            '"ann:opaque-value"',
        ];
        yield 'headers' => [
            ProxyConfigSecret::headers(['X-Key' => self::HIDDEN]),
            AuthMechanism::Headers,
            '{"X-Key":"opaque-value"}',
        ];
    }

    #[Test]
    public function readsAPageOfTheProxyConfigs(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[' . self::config('c1', '"Basic"', '"ann:opaque-value"') . ']',
        ));

        $page = $this->permit->proxyConfigs()->list(page: 2, perPage: 5);

        self::assertSame(['c1'], self::ids($page));
        self::assertSame('Basic', $page->items[0]->authMechanism);
        self::assertTrue(
            $page->items[0]->secret?->equals(ProxyConfigSecret::basic('ann', self::HIDDEN)),
        );
        foreach (Values::forms($page) as $form => $text) {
            self::assertStringNotContainsString(self::HIDDEN, $text, $form);
        }
        $this->assertSent('GET', self::CONFIGS . '?page=2&per_page=5');
    }

    #[Test]
    public function readsAllProxyConfigsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::config('c1') . ']'),
            StubServer::reply(200, '[' . self::config('c2') . ']'),
            StubServer::reply(200, '[]'),
        );

        self::assertSame(['c1', 'c2'], self::ids($this->permit->proxyConfigs()->all()));
        $this->assertRequest(0, 'GET', self::CONFIGS . '?page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::CONFIGS . '?page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::CONFIGS . '?page=3&per_page=100');
    }

    #[Test]
    #[DataProvider('secrets')]
    public function readsEachKindOfSecret(
        ProxyConfigSecret $secret,
        AuthMechanism $mechanism,
        string $json,
    ): void {
        $this->server->then(StubServer::reply(
            200,
            self::config('c1', "\"{$mechanism->value}\"", $json),
        ));

        $config = $this->permit->proxyConfigs()->get('a b');

        self::assertSame($mechanism->value, $config->authMechanism);
        self::assertTrue($config->secret?->equals($secret));
        $this->assertSent('GET', self::CONFIGS . '/a%20b');
    }

    #[Test]
    #[DataProvider('secrets')]
    public function sendsTheAuthMechanismOfTheSecret(
        ProxyConfigSecret $secret,
        AuthMechanism $mechanism,
        string $json,
    ): void {
        $this->replies(4);
        $credential = "\"auth_mechanism\":\"{$mechanism->value}\",\"secret\":{$json}";
        $configs = $this->permit->proxyConfigs();

        foreach ([NotSet::Value, $mechanism, $mechanism->value] as $given) {
            $configs->create(new ProxyConfigCreate('stripe', 'Stripe', $given, secret: $secret));
        }
        $configs->update('a b', new ProxyConfigUpdate(secret: $secret));

        foreach ([0, 1, 2] as $index) {
            $body = "{\"key\":\"stripe\",\"name\":\"Stripe\",{$credential}}";
            $this->assertRequest($index, 'POST', self::CONFIGS, $body);
        }
        $this->assertRequest(3, 'PATCH', self::CONFIGS . '/a%20b', "{{$credential}}");
    }

    /** @return iterable<string, array{ProxyConfigSecret, AuthMechanism|string|null, string}> */
    public static function otherMechanisms(): iterable
    {
        $token = ProxyConfigSecret::bearer(self::HIDDEN);
        $password = ProxyConfigSecret::basic('ann', self::HIDDEN);
        $headers = ProxyConfigSecret::headers(['X-Key' => self::HIDDEN]);
        yield 'no mechanism for a token' => [$token, null, 'Bearer'];
        yield 'no mechanism for headers' => [$headers, null, 'Headers'];
        yield 'a password as a token' => [$password, AuthMechanism::Bearer, 'Basic'];
        yield 'a password as a token, by its text' => [$password, 'Bearer', 'Basic'];
        yield 'a token as headers' => [$token, AuthMechanism::Headers, 'Bearer'];
        yield 'headers as a password' => [$headers, AuthMechanism::Basic, 'Headers'];
    }

    #[Test]
    #[DataProvider('otherMechanisms')]
    public function refusesAnotherAuthMechanismThanThatOfTheSecret(
        ProxyConfigSecret $secret,
        AuthMechanism|string|null $given,
        string $needed,
    ): void {
        $configs = $this->permit->proxyConfigs();
        $create = new ProxyConfigCreate('stripe', 'Stripe', $given, secret: $secret);
        $update = new ProxyConfigUpdate($given, secret: $secret);
        $calls = [
            static fn(): mixed => $configs->create($create),
            static fn(): mixed => $configs->update('stripe', $update),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('The auth mechanism was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame(
                    "The secret needs the auth mechanism {$needed}. Leave out authMechanism, or"
                        . ' give another secret.',
                    $e->getMessage(),
                );
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function sendsAnAuthMechanismThatThisVersionDoesNotKnow(): void
    {
        $this->replies(1);

        $this->permit->proxyConfigs()->update('stripe', new ProxyConfigUpdate(
            'Digest',
            secret: ProxyConfigSecret::basic('ann', self::HIDDEN),
        ));

        $this->assertSent(
            'PATCH',
            self::CONFIGS . '/stripe',
            '{"auth_mechanism":"Digest","secret":"ann:opaque-value"}',
        );
    }

    /** @return iterable<string, array{string}> */
    public static function textsThatWereRead(): iterable
    {
        yield 'a text that can be a token or a password' => ['ann:opaque-value'];
        yield 'the text that stands for the stored secret' => ['********'];
    }

    #[Test]
    #[DataProvider('textsThatWereRead')]
    public function keepsTheAuthMechanismForASecretThatWasRead(string $text): void
    {
        $this->server->then(StubServer::reply(200, self::config('c1', '"Basic"', "\"{$text}\"")));
        $this->replies(1);
        $configs = $this->permit->proxyConfigs();

        $configs->update('stripe', new ProxyConfigUpdate(secret: $configs->get('stripe')->secret));

        $body = "{\"secret\":\"{$text}\"}";
        $this->assertRequest(1, 'PATCH', self::CONFIGS . '/stripe', $body);
    }

    /** Without an auth mechanism, the API takes every text for a token. */
    #[Test]
    public function asksForTheAuthMechanismOfAPasswordThatWasRead(): void
    {
        $this->server->then(StubServer::reply(
            200,
            self::config('c1', '"Basic"', '"ann:opaque-value"'),
        ));
        $this->replies(1);
        $configs = $this->permit->proxyConfigs();
        $read = $configs->get('stripe');

        try {
            $configs->create(new ProxyConfigCreate('copy', 'Copy', secret: $read->secret));
            self::fail('The secret was not refused.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame(
                'The secret was read from a proxy config, and can be a token, or a user and a'
                    . ' password. Set the authMechanism of that proxy config too.',
                $e->getMessage(),
            );
        }
        $configs->create(
            new ProxyConfigCreate('copy', 'Copy', $read->authMechanism, secret: $read->secret),
        );

        self::assertCount(2, $this->server->requests());
        $this->assertRequest(
            1,
            'POST',
            self::CONFIGS,
            '{"key":"copy","name":"Copy","auth_mechanism":"Basic","secret":"ann:opaque-value"}',
        );
    }

    #[Test]
    public function removesTheCredential(): void
    {
        $this->replies(2);
        $configs = $this->permit->proxyConfigs();

        $configs->create(new ProxyConfigCreate('stripe', 'Stripe', null, secret: null));
        $configs->update('stripe', new ProxyConfigUpdate(null, secret: null));

        $this->assertRequest(
            0,
            'POST',
            self::CONFIGS,
            '{"key":"stripe","name":"Stripe","auth_mechanism":null,"secret":null}',
        );
        $this->assertRequest(
            1,
            'PATCH',
            self::CONFIGS . '/stripe',
            '{"auth_mechanism":null,"secret":null}',
        );
    }

    /** PHP makes this text of a Secret if the file of the caller has no strict types. */
    #[Test]
    public function sendsNoBlankCredentialThatWasRead(): void
    {
        $secret = ProxyConfigSecret::read(' : ', 'reply.secret');
        $configs = $this->permit->proxyConfigs();
        $calls = [
            static fn() => $configs->create(new ProxyConfigCreate('stripe', 'S', secret: $secret)),
            static fn() => $configs->update('stripe', new ProxyConfigUpdate(secret: $secret)),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('The secret was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame(
                    'secret has a blank credential. For a proxy config without a credential, clear'
                        . ' secret and authMechanism with null.',
                    $e->getMessage(),
                );
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function keepsTheCredentialIfTheNewOneIsTheTextFormOfASecret(): void
    {
        $configs = $this->permit->proxyConfigs();
        $secret = ProxyConfigSecret::bearer((string) new Secret(Values::SECRET));

        try {
            $configs->update('payments', new ProxyConfigUpdate(secret: $secret));
            self::fail('The text form of a Secret was sent.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame(
                'update.secret has the text form of a Secret. '
                    . 'Pass what its method reveal() returns.',
                $e->getMessage(),
            );
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function refusesAModelInPlaceOfAKey(): void
    {
        $config = new ProxyConfigCreate((string) new CheckUser('ann'), 'Payments', secret: null);

        try {
            $this->permit->proxyConfigs()->create($config);
            self::fail('The text form of a model was sent.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame(
                'proxyConfig.key is the text form of a model. Pass the key that the model has.',
                $e->getMessage(),
            );
        }
        $this->assertNothingSent();
    }

    /** The SDK could not find a credential in the headers of a rule that is an array. */
    #[Test]
    public function refusesAMappingRuleOfAnotherType(): void
    {
        $configs = $this->permit->proxyConfigs();
        $rule = ['http_method' => 'get', 'url' => '/x', 'resource' => 'charge'];
        // @phpstan-ignore argument.type (PHP can't check the values of an array.)
        $create = new ProxyConfigCreate('stripe', 'Stripe', null, [$rule], null);
        $created = new MappingRule('get', '/x', 'charge');
        $change = new MappingRuleUpdate('get', '/x', 'charge');
        // @phpstan-ignore argument.type (PHP can't check the values of an array.)
        $update = new ProxyConfigUpdate(mappingRules: [$change, $created]);
        $calls = [
            'mappingRules[0] is a value of the type array, and not a ' . MappingRule::class
                => static fn(): mixed => $configs->create($create),
            'mappingRules[1] is a value of the type ' . MappingRule::class . ', and not a '
                . MappingRuleUpdate::class => static fn(): mixed => $configs->update('k', $update),
        ];
        foreach ($calls as $message => $call) {
            try {
                $call();
                self::fail('The mapping rule was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame("{$message}.", $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function leavesAHeaderThatIsNoTextToTheApi(): void
    {
        $this->replies(1);
        // @phpstan-ignore argument.type (PHP can't check the values of an array.)
        $rule = new MappingRuleUpdate('get', '/x', 'charge', headers: ['X-Version' => 5]);

        $this->permit->proxyConfigs()->update('k', new ProxyConfigUpdate(mappingRules: [$rule]));

        $this->assertSent(
            'PATCH',
            self::CONFIGS . '/k',
            '{"mapping_rules":[{"http_method":"get","url":"/x","resource":"charge",'
                . '"headers":{"X-Version":5}}]}',
        );
    }

    /** The PDP has no proxy configs, although their path is one of the facts API. */
    #[Test]
    public function asksThePermitApiAlsoIfFactsGoThroughThePdp(): void
    {
        $this->replies(1);

        $this->client(factsViaPdp: true)->proxyConfigs()->get('stripe');

        $this->assertSent('GET', self::CONFIGS . '/stripe');
    }

    #[Test]
    public function deletesAProxyConfig(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->proxyConfigs()->delete('a b');

        $this->assertSent('DELETE', self::CONFIGS . '/a%20b');
    }

    /**
     * A call, and what the reply repeats. The trace of an exception shows a text that a test gets,
     * so this is a Secret.
     *
     * @return iterable<string, array{\Closure(Permit): mixed, Secret}>
     */
    public static function echoes(): iterable
    {
        $value = new Secret(self::HIDDEN);
        $password = 'ann:' . self::HIDDEN;
        $basic = ProxyConfigSecret::basic('ann', self::HIDDEN);
        $sent = [
            'a token' => [ProxyConfigSecret::bearer(self::HIDDEN), $value],
            'a short token' => [ProxyConfigSecret::bearer('pw7'), new Secret('pw7')],
            'a user and a password' => [$basic, new Secret($password)],
            'a password' => [$basic, $value],
            'a password in Base64' => [$basic, new Secret(base64_encode($password))],
            'a header' => [ProxyConfigSecret::headers(['X-Key' => self::HIDDEN]), $value],
        ];
        foreach ($sent as $name => [$secret, $echo]) {
            $create = new ProxyConfigCreate('stripe', 'Stripe', secret: $secret);
            yield "create with {$name}" => [self::creating($create), $echo];
            yield "update with {$name}" => [
                self::updating(new ProxyConfigUpdate(secret: $secret)),
                $echo,
            ];
        }
        $headers = ['Authorization' => 'Basic ' . self::HIDDEN, 'X-Region' => 'eu'];
        $rule = new MappingRule(MappingRuleHttpMethod::Get, '/x', 'charge', headers: $headers);
        $plain = new MappingRule(MappingRuleHttpMethod::Post, '/x', 'charge');
        $sameHeader = new MappingRule('put', '/x', 'charge', headers: ['Authorization' => 'none']);
        $change = new MappingRuleUpdate('get', '/x', 'charge', headers: $headers);
        $create = new ProxyConfigCreate('k', 'n', null, [$plain, $rule, $sameHeader], null);
        yield 'create with a header of a mapping rule' => [self::creating($create), $value];
        yield 'update with a header of a mapping rule' => [
            self::updating(new ProxyConfigUpdate(mappingRules: [$change])),
            $value,
        ];
    }

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('echoes')]
    public function hidesACredentialThatAnErrorRepeats(\Closure $call, Secret $hidden): void
    {
        $echo = $hidden->reveal();
        $text = "cannot use {$echo} here";
        $this->server->then(
            StubServer::reply(400, json_encode(
                ['message' => $text, 'additional_info' => [$echo => [$text]]],
                JSON_THROW_ON_ERROR,
            )),
            StubServer::reply(422, json_encode(
                ['detail' => [['loc' => ['body', 'secret'], 'msg' => $text, 'type' => 'value']]],
                JSON_THROW_ON_ERROR,
            )),
            StubServer::reply(400, json_encode(['message' => $text], JSON_THROW_ON_ERROR)),
        );

        try {
            $call($this->permit);
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('cannot use [REDACTED] here', $e->detail);
            self::assertStringNotContainsString($echo, print_r($e->additionalInfo, true));
        }
        try {
            $call($this->permit);
            self::fail('The error was not thrown.');
        } catch (ValidationException $e) {
            self::assertStringNotContainsString($echo, print_r($e->errors, true));
        }
        $permit = $this->permit;
        $trace = Values::trace(static fn(): mixed => $call($permit));
        self::assertStringNotContainsString($echo, $trace);
    }

    /** A header of a mapping rule is mostly an ordinary word, which an error can have too. */
    #[Test]
    #[DataProvider('ordinaryHeaders')]
    public function keepsAnErrorWithTheTextOfAnOrdinaryHeader(string $value): void
    {
        $this->server->then(StubServer::reply(
            400,
            '{"id":"4f1a-81c1","message":"field 1 of a rule is true"}',
        ));
        $rule = new MappingRuleUpdate('get', '/x', 'charge', headers: ['X-Match' => $value]);

        try {
            $this->permit->proxyConfigs()->update(
                'stripe',
                new ProxyConfigUpdate(mappingRules: [$rule]),
            );
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('field 1 of a rule is true', $e->detail);
            self::assertSame('4f1a-81c1', $e->requestId);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function ordinaryHeaders(): iterable
    {
        foreach (['1', 'a', ' ', '            ', 'true', 'Bearer 1'] as $value) {
            yield "\"{$value}\"" => [$value];
        }
    }

    #[Test]
    #[DataProvider('unusableReplies')]
    public function showsNoSecretOfAReplyThatItCannotUse(string $body): void
    {
        $this->server->then(StubServer::reply(200, $body));
        $permit = $this->permit;

        $trace = Values::trace(static fn(): mixed => $permit->proxyConfigs()->get('stripe'));

        self::assertStringContainsString(UnexpectedResponseException::class, $trace);
        self::assertStringNotContainsString(self::HIDDEN, $trace);
    }

    /** @return iterable<string, array{string}> */
    public static function unusableReplies(): iterable
    {
        foreach (self::secrets() as $name => [, , $json]) {
            $config = self::config('c1', '"Bearer"', $json);
            yield "{$name}, and an ID that is a number" => [str_replace('"c1"', '1', $config)];
            yield "{$name} in a list" => [self::config('c1', '"Bearer"', "[{$json}]")];
        }
    }

    private function replies(int $count): void
    {
        $reply = StubServer::reply(200, self::config('c1'));
        $this->server->then(...array_fill(0, $count, $reply));
    }

    /** @return \Closure(Permit): mixed */
    private static function creating(ProxyConfigCreate $config): \Closure
    {
        return static fn(Permit $permit): mixed => $permit->proxyConfigs()->create($config);
    }

    /** @return \Closure(Permit): mixed */
    private static function updating(ProxyConfigUpdate $update): \Closure
    {
        return static fn(Permit $permit): mixed => $permit->proxyConfigs()->update(
            'stripe',
            $update,
        );
    }

    /**
     * @param iterable<ProxyConfigRead> $configs
     * @return list<string>
     */
    private static function ids(iterable $configs): array
    {
        $ids = [];
        foreach ($configs as $config) {
            $ids[] = $config->id;
        }

        return $ids;
    }

    /** Returns the JSON of a proxy config, with the JSON of its auth mechanism and its secret. */
    private static function config(
        string $id,
        string $mechanism = 'null',
        string $secret = 'null',
    ): string {
        return \sprintf(self::CONFIG, $id, $mechanism, $secret);
    }
}
