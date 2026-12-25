<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\Internal\Http\Call;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Route;
use Permit\ProxyConfigSecret;
use Permit\Secret;
use Permit\Tests\Support\Values;
use Permit\Tests\Unit\Json\Sample;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CallTest extends TestCase
{
    #[Test]
    public function startsWithoutAnythingToSend(): void
    {
        $route = Route::get('get_user', '/v2/facts/{proj_id}/{env_id}/users/{user_id}');

        $call = Call::inScope($route, 'ann');

        self::assertSame($route, $call->route);
        self::assertTrue($call->inScope);
        self::assertSame(['ann'], $call->keys);
        self::assertSame('', $call->query->text());
        self::assertSame(0.0, $call->wait);
        self::assertSame([], $call->headers());
        self::assertNull($call->body());
        self::assertSame([], $call->secrets());
        self::assertFalse(Call::of($route, 'p', 'e', 'ann')->inScope);
    }

    #[Test]
    public function keepsWhatWasSetBefore(): void
    {
        $empty = Call::of(self::route(), 'a');

        $call = $empty
            ->withQuery(Query::of(['page' => 2]))
            ->withBody('body', ['a' => 1])
            ->withHeader('X-One', '1')
            ->withHeader('X-Two', '2')
            ->withSecrets(['s1'])
            ->withWait(1.5)
            ->withWait(2.0)
            ->withSecrets(['s2']);

        self::assertSame(['a'], $call->keys);
        self::assertSame('page=2', $call->query->text());
        self::assertSame('{"a":1}', $call->body());
        self::assertSame(['X-One' => '1', 'X-Two' => '2'], $call->headers());
        self::assertSame(3.5, $call->wait);
        self::assertSame(['s1', 's2'], $call->secrets());
        self::assertNull($empty->body());
        self::assertSame([], $empty->secrets());
    }

    #[Test]
    public function encodesTheBodyAtOnce(): void
    {
        $call = Call::of(self::route(), 'a');

        self::assertSame('{}', $call->withBody('body', new \stdClass())->body());
        self::assertSame('[]', $call->withBody('body', [])->body());
        self::assertSame('{"key":"ann"}', $call->withBody('user', new Sample('ann'))->body());

        $this->expectExceptionObject(new \InvalidArgumentException(
            'user.attributes.name is not valid UTF-8.',
        ));

        $call->withBody('user', new Sample('ann', attributes: ['name' => "\xFF"]));
    }

    #[Test]
    public function limitsANumberOnlyWhereTheApiStoresIt(): void
    {
        $body = ['n' => 1e30];
        $decision = Call::of(Route::decision('check', '/allowed'))->withBody('request', $body);
        self::assertSame('{"n":1.0e+30}', $decision->body());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('body.n is a number outside');

        Call::of(Route::post('create_tenant', '/v2/x'))->withBody('body', $body);
    }

    #[Test]
    public function findsEachSecretInTheBody(): void
    {
        $inner = new Sample('b', secret: ProxyConfigSecret::basic('user-b', 'password-b'));
        $body = [
            'operations' => [new Sample('a', secret: new Secret('secret-a'), parts: [$inner])],
            'other' => (object) ['deep' => [new Secret('secret-c')]],
        ];

        $call = Call::of(Route::post('x', '/v2/x'))->withBody('body', $body);

        self::assertStringContainsString('"secret":"secret-a"', (string) $call->body());
        self::assertEqualsCanonicalizing(
            [
                'secret-a',
                'user-b:password-b',
                'password-b',
                base64_encode('user-b:password-b'),
                'secret-c',
            ],
            $call->secrets(),
        );
    }

    #[Test]
    public function sendsATokenInPlaceOfTheApiKey(): void
    {
        $call = Call::of(self::route(), 'a')->withBearer(new Secret('token-1'));

        self::assertSame(['Authorization' => 'Bearer token-1'], $call->headers());
        self::assertSame(['token-1'], $call->secrets());
    }

    /** @return iterable<string, array{string, list<string>, list<string>}> */
    public static function secrets(): iterable
    {
        yield 'a short one' => ['abc', ['abc'], []];
        yield 'seven characters' => ['1234567', ['1234567'], []];
        yield 'eight characters' => ['12345678', ['12345678'], ['12345678']];
        yield 'seven characters in more bytes' => ['ééééééé', ['ééééééé'], []];
        yield 'a scheme' => [
            'Bearer 12345678',
            ['Bearer 12345678', '12345678'],
            ['Bearer 12345678', '12345678'],
        ];
        yield 'a scheme with a short token' => [
            " basic  abc\n",
            [" basic  abc\n", 'abc'],
            [" basic  abc\n"],
        ];
        yield 'nothing' => ['', [], []];
        yield 'spaces' => ["  \n     ", [], []];
    }

    /**
     * @param list<string> $kept
     * @param list<string> $possible
     */
    #[Test]
    #[DataProvider('secrets')]
    public function keepsSecretsForTheRedactor(string $secret, array $kept, array $possible): void
    {
        $call = Call::of(self::route(), 'a');

        self::assertSame($kept, $call->withSecrets([$secret])->secrets());
        self::assertSame($possible, $call->withPossibleSecrets([$secret])->secrets());
    }

    #[Test]
    public function goesThroughTheContainerWithoutAScope(): void
    {
        $route = Route::post('create_user', '/v2/facts/{proj_id}/{env_id}/users');
        $call = Call::inScope($route)->withBody('user', new Sample('ann'))->withSecrets(['s1']);

        $changed = $call->throughContainer();

        self::assertSame('/facts/users', $changed->route->template);
        self::assertTrue($changed->route->containerOnly);
        self::assertFalse($changed->inScope);
        self::assertSame($call->body(), $changed->body());
        self::assertSame(['s1'], $changed->secrets());
    }

    #[Test]
    public function showsNoCredential(): void
    {
        $call = Call::of(self::route(), 'a')
            ->withBody('body', ['secret' => new Secret(Values::SECRET), 'url' => Values::SECRET])
            ->withBearer(new Secret(Values::SECRET))
            ->withHeader('X-Key', Values::SECRET);

        foreach (Values::forms($call) as $form => $text) {
            self::assertStringNotContainsString(Values::SECRET, $text, $form);
        }
    }

    private static function route(): Route
    {
        return Route::post('update_x', '/v2/x/{x_id}');
    }
}
