<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\Internal\Http\Call;
use Permit\Internal\Http\Endpoint;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Route;
use Permit\Scope;
use Permit\Secret;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EndpointTest extends TestCase
{
    private const string USER = '/v2/facts/{proj_id}/{env_id}/users/{user_id}/roles';

    /** @return iterable<string, array{string, string, bool}> The key, its segment, and for the PDP */
    public static function sendableKeys(): iterable
    {
        yield 'an e-mail' => ['alice@acme.com', 'alice%40acme.com', true];
        yield 'a space' => ['a b', 'a%20b', true];
        yield 'spaces at the ends' => [' a ', '%20a%20', true];
        yield 'a plus' => ['a+b', 'a%2Bb', true];
        yield 'separators' => ['a:b|c&d=e,f;g', 'a%3Ab%7Cc%26d%3De%2Cf%3Bg', true];
        yield 'unreserved' => ['a-b_c.d~e', 'a-b_c.d~e', true];
        yield 'three dots' => ['...', '...', true];
        yield 'a dot at the start' => ['.a', '.a', true];
        yield 'dots inside' => ['a..b', 'a..b', true];
        yield 'a percent sign' => ['100%', '100%25', true];
        yield 'an accent' => ['été', '%C3%A9t%C3%A9', true];
        yield 'an emoji' => ['😀', '%F0%9F%98%80', true];
        yield 'a placeholder' => ['{env_id}', '%7Benv_id%7D', true];
        yield 'zero' => ['0', '0', true];
        yield 'a question mark' => ['a?b', 'a%3Fb', false];
        yield 'a number sign' => ['a#b', 'a%23b', false];
        yield 'a backslash' => ['a\b', 'a%5Cb', false];
        yield 'dots after a backslash, and more' => ['a\..b', 'a%5C..b', false];
        yield 'an escaped slash' => ['a%2Fb', 'a%252Fb', false];
        yield 'escaped dots' => ['%2e%2e', '%252e%252e', false];
        yield 'a semicolon at the end' => ['a;', 'a%3B', false];
    }

    #[Test]
    #[DataProvider('sendableKeys')]
    public function encodesAKeyAsOneSegment(string $key, string $segment, bool $throughPdp): void
    {
        $call = Call::inScope(Route::get('list_roles', self::USER), $key);
        $scope = new Scope('p', 'e');
        $path = "/v2/facts/p/e/users/{$segment}/roles";

        $request = self::api()->request($call, $scope);
        self::assertSame("https://api.permit.io{$path}", $request->url);

        if (!$throughPdp) {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('list_roles: user_id has ');
        }
        self::pdp()->check($call);
        self::assertSame("http://pdp:7766{$path}", self::pdp()->request($call, $scope)->url);
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'nothing' => ['', 'is blank.'];
        yield 'a space' => [' ', 'is blank.'];
        yield 'a no-break space' => ["\u{A0}", 'is blank.'];
        yield 'a dot' => ['.', 'has a dot segment'];
        yield 'two dots' => ['..', 'has a dot segment'];
        yield 'dots before a backslash' => ['..\a', 'has a dot segment'];
        yield 'dots after a backslash' => ['a\..', 'has a dot segment'];
        yield 'dots between backslashes' => ['a\.\b', 'has a dot segment'];
        yield 'a slash' => ['a/b', 'has a slash'];
        yield 'another path' => ['../tenants/t', 'has a '];
        yield 'a line break' => ["a\nb", 'has a control character'];
        yield 'a line break at the end' => ["a\n", 'has a control character'];
        yield 'a null character' => ["a\0b", 'has a control character'];
        yield 'a control character above 127' => ["a\u{85}b", 'has a control character'];
        yield 'half of a character' => ["a\xED\xA0\x80", 'is not valid UTF-8.'];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyWithAnotherMeaning(string $key, string $problem): void
    {
        $call = Call::inScope(Route::get('list_roles', self::USER), $key);
        foreach ([self::api(), self::pdp()] as $endpoint) {
            try {
                $endpoint->check($call);
                self::fail('The key was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertStringStartsWith("list_roles: user_id {$problem}", $e->getMessage());
            }
        }
    }

    #[Test]
    public function refusesAnotherNumberOfKeys(): void
    {
        $route = Route::get('list_roles', self::USER);
        foreach ([Call::inScope($route), Call::inScope($route, 'a', 'b'), Call::of($route, 'a')] as $call) {
            try {
                self::api()->check($call);
                self::fail('The keys were not refused.');
            } catch (\LogicException $e) {
                self::assertStringEndsWith(' keys do not fill the path ' . self::USER, $e->getMessage());
            }
        }
    }

    #[Test]
    public function takesAllKeysFromTheCaller(): void
    {
        $route = Route::get('get_environment', '/v2/projects/{proj_id}/envs/{env_id}');
        $call = Call::of($route, 'a b', 'c');

        self::assertSame(
            'https://api.permit.io/v2/projects/a%20b/envs/c',
            self::api()->request($call)->url,
        );
    }

    /** @return iterable<string, array{Call, string}> */
    public static function scopesWithAnotherMeaning(): iterable
    {
        yield 'a project' => [
            Call::of(Route::get('get_project', '/v2/projects/{proj_id}'), 'a?b'),
            'get_project: proj_id has one of',
        ];
        $environment = Route::get('get_environment', '/v2/projects/{proj_id}/envs/{env_id}');
        yield 'an environment' => [
            Call::of($environment, 'a', 'b?c'),
            'get_environment: env_id has one of',
        ];
    }

    #[Test]
    #[DataProvider('scopesWithAnotherMeaning')]
    public function refusesAScopeWithAnotherMeaning(Call $call, string $problem): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($problem);

        self::api()->check($call);
    }

    /** @return iterable<string, array{?Scope, string}> */
    public static function shortScopes(): iterable
    {
        yield 'none' => [null, 'project'];
        yield 'of an organization' => [new Scope(null), 'project'];
        yield 'of a project' => [new Scope('p'), 'environment'];
    }

    #[Test]
    #[DataProvider('shortScopes')]
    public function saysWhichPartOfTheScopeIsMissing(?Scope $scope, string $part): void
    {
        $call = Call::inScope(Route::get('list_roles', self::USER), 'ann');
        self::api()->check($call);

        $this->expectExceptionObject(new \InvalidArgumentException(
            "list_roles needs the {$part}, and neither the API key nor the scope of this client has"
                . ' one. Use withScope to choose it.',
        ));

        self::api()->request($call, $scope);
    }

    #[Test]
    public function sendsTheHeadersOfEachRequest(): void
    {
        $call = Call::of(Route::get('get_x', '/v2/x'))->withQuery(Query::of(['a' => 'b c']));

        $request = self::api()->request($call);

        self::assertSame('GET', $request->method);
        self::assertSame('https://api.permit.io/v2/x?a=b%20c', $request->url);
        self::assertNull($request->body);
        self::assertSame([
            'Authorization' => 'Bearer ' . Values::SECRET,
            'Accept' => 'application/json',
            'User-Agent' => 'permit-php/1.0.0 (PHP ' . PHP_VERSION . ')',
            'X-Permit-SDK-Language' => 'php',
            'X-Permit-SDK-Version' => 'php:1.0.0',
        ], $request->headers);
    }

    #[Test]
    public function sendsTheBodyAndTheHeadersOfTheCall(): void
    {
        $call = Call::of(Route::post('create_x', '/v2/x'))
            ->withBody('body', ['a' => 1])
            ->withHeader('X-Tenant-ID', 'acme')
            ->withBearer(new Secret('token-1'));

        $request = self::api()->request($call);

        self::assertSame('{"a":1}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertSame('acme', $request->headers['X-Tenant-ID'] ?? null);
        self::assertSame('Bearer token-1', $request->headers['Authorization'] ?? null);
    }

    #[Test]
    public function opensANewConnectionForAWrite(): void
    {
        $write = Call::of(Route::delete('delete_x', '/v2/x'));
        $read = Call::of(Route::decision('check', '/allowed'));

        self::assertTrue(self::api()->request($write)->newConnection);
        self::assertFalse(self::api()->request($read)->newConnection);
    }

    /** @return iterable<string, array{string, bool, bool}> URL, loopback, direct */
    public static function hosts(): iterable
    {
        yield 'the API' => ['https://api.permit.io', false, false];
        yield 'http:' => ['http://pdp:7766', false, true];
        yield 'http: in capitals' => ['HTTP://pdp:7766', false, true];
        yield 'localhost' => ['https://localhost:7766', true, true];
        yield 'localhost in capitals' => ['https://LocalHost', true, true];
        yield 'an address' => ['https://127.0.0.1:7766/base', true, true];
        yield 'another address' => ['http://127.1.2.3', true, true];
        yield 'an IPv6 address' => ['https://[::1]:7766', true, true];
        yield 'a longer name' => ['https://127.0.0.1.example.com', false, false];
        yield 'a longer name of localhost' => ['https://localhost.example.com', false, false];
        yield 'another IPv6 address' => ['https://[::2]', false, false];
    }

    #[Test]
    #[DataProvider('hosts')]
    public function knowsWhatTheHostIs(string $url, bool $loopback, bool $direct): void
    {
        $endpoint = Endpoint::pdp($url, new Secret(Values::SECRET));

        self::assertSame($loopback, $endpoint->isLoopback);
        self::assertSame($direct, $endpoint->isDirect);
        $request = $endpoint->request(Call::of(Route::get('x', '/x')));
        self::assertSame($direct, $request->direct);
    }

    #[Test]
    public function knowsWhichServerItIs(): void
    {
        $key = new Secret(Values::SECRET);

        self::assertFalse(self::api()->isPdp);
        self::assertTrue(self::pdp()->isPdp);
        self::assertFalse(self::pdp()->isCloudPdp);
        self::assertTrue(Endpoint::pdp('https://cloudpdp.api.permit.io', $key)->isCloudPdp);
        self::assertTrue(Endpoint::pdp('https://CloudPDP.api.permit.io./x', $key)->isCloudPdp);
        self::assertFalse(Endpoint::pdp('https://cloudpdp.api.permit.io.example', $key)->isCloudPdp);
    }

    /** @return iterable<string, array{string, string}> */
    public static function addresses(): iterable
    {
        yield 'a port' => ['http://localhost:7766', 'http://localhost:7766'];
        yield 'a path' => ['https://proxy.acme.com/permit', 'https://proxy.acme.com'];
        yield 'IPv6' => ['http://[::1]:7766/a', 'http://[::1]:7766'];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function keepsTheBasePathAndNamesTheAddress(string $url, string $address): void
    {
        $endpoint = Endpoint::api($url, new Secret(Values::SECRET));

        self::assertSame($address, $endpoint->address);
        $request = $endpoint->request(Call::of(Route::get('x', '/v2/x')));
        self::assertSame("{$url}/v2/x", $request->url);
    }

    #[Test]
    public function refusesAUrlWithoutAHost(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Endpoint::api('api.permit.io', new Secret(Values::SECRET));
    }

    #[Test]
    public function hidesTheKey(): void
    {
        $endpoint = self::api();

        self::assertSame('x [REDACTED]', $endpoint->redactor->clean('x ' . Values::SECRET));
        foreach (Values::forms($endpoint) as $form => $text) {
            self::assertStringNotContainsString(Values::SECRET, $text, $form);
        }
    }

    private static function api(): Endpoint
    {
        return Endpoint::api('https://api.permit.io', new Secret(Values::SECRET));
    }

    private static function pdp(): Endpoint
    {
        return Endpoint::pdp('http://pdp:7766', new Secret(Values::SECRET));
    }
}
