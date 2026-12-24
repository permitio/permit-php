<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\Internal\Http\Resend;
use Permit\Internal\Http\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RouteTest extends TestCase
{
    /** @return iterable<string, array{Route, string, Resend, bool}> */
    public static function routes(): iterable
    {
        yield 'get' => [Route::get('x', '/v2/x'), 'GET', Resend::IfFailed, true];
        yield 'post' => [Route::post('x', '/v2/x'), 'POST', Resend::IfRefused, false];
        yield 'put' => [Route::put('x', '/v2/x'), 'PUT', Resend::IfFailed, false];
        yield 'patch' => [Route::patch('x', '/v2/x'), 'PATCH', Resend::IfRefused, false];
        yield 'delete' => [Route::delete('x', '/v2/x'), 'DELETE', Resend::IfFailed, false];
        yield 'decision' => [Route::decision('x', '/v2/x'), 'POST', Resend::IfFailed, true];
        yield 'post with a rule' => [
            Route::post('x', '/v2/x', Resend::Never),
            'POST',
            Resend::Never,
            false,
        ];
        yield 'put with a rule' => [
            Route::put('x', '/v2/x', Resend::IfFailedOrConflict),
            'PUT',
            Resend::IfFailedOrConflict,
            false,
        ];
    }

    #[Test]
    #[DataProvider('routes')]
    public function knowsWhatItsMethodAllows(
        Route $route,
        string $method,
        Resend $resend,
        bool $reads,
    ): void {
        self::assertSame('x', $route->operation);
        self::assertSame('/v2/x', $route->template);
        self::assertSame($method, $route->method);
        self::assertSame($resend, $route->resend);
        self::assertSame($reads, $route->reads);
        self::assertFalse($route->containerOnly);
        self::assertFalse($route->waits);
    }

    #[Test]
    public function changesOneRuleAndKeepsTheOthers(): void
    {
        $route = Route::decision('x', '/v2/x');

        $changed = $route->onlyInContainer()->thatWaits()->withResend(Resend::Never);

        self::assertTrue($changed->containerOnly);
        self::assertTrue($changed->waits);
        self::assertTrue($changed->reads);
        self::assertSame(Resend::Never, $changed->resend);
        self::assertSame(['x', 'POST', '/v2/x'], [
            $changed->operation,
            $changed->method,
            $changed->template,
        ]);
        self::assertFalse($route->containerOnly);
    }

    /** @return iterable<string, array{string}> */
    public static function brokenTemplates(): iterable
    {
        yield 'no slash at the start' => ['v2/x'];
        yield 'a slash at the end' => ['/v2/'];
        yield 'an empty part' => ['/v2//x'];
        yield 'a key inside a part' => ['/a{b}'];
        yield 'a query' => ['/v2/x?a=b'];
        yield 'a line break' => ["/v2/x\n"];
        yield 'nothing' => [''];
    }

    #[Test]
    #[DataProvider('brokenTemplates')]
    public function refusesABrokenTemplate(string $template): void
    {
        $this->expectException(\LogicException::class);

        Route::get('x', $template);
    }

    #[Test]
    public function goesThroughTheContainer(): void
    {
        $route = Route::put('replace_user', '/v2/facts/{proj_id}/{env_id}/users/{user_id}')
            ->thatWaits()
            ->withResend(Resend::IfFailedOrConflict);

        $changed = $route->throughContainer();

        self::assertSame('/facts/users/{user_id}', $changed->template);
        self::assertTrue($changed->containerOnly);
        self::assertTrue($changed->waits);
        self::assertSame(Resend::IfFailedOrConflict, $changed->resend);
        self::assertSame(['replace_user', 'PUT'], [$changed->operation, $changed->method]);
    }

    #[Test]
    public function sendsOnlyFactsThroughTheContainer(): void
    {
        $this->expectExceptionObject(new \LogicException(
            'list_roles is not a call of the facts API.',
        ));

        Route::get('list_roles', '/v2/schema/{proj_id}/{env_id}/roles')->throughContainer();
    }
}
