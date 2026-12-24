<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

use Permit\CheckUser;
use Permit\Model\UserCreate;
use Permit\Page;
use Permit\RetryPolicy;
use Permit\Secret;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What the stub server of the spec kit compares is what the SDK returned, and nothing else. */
final class ResultTest extends TestCase
{
    /** @return iterable<string, array{mixed, string}> */
    public static function results(): iterable
    {
        yield 'nothing' => [null, 'null'];
        yield 'a list' => [[], '[]'];
        yield 'an object' => [new \stdClass(), '{}'];
        yield 'a model' => [
            new UserCreate('a', firstName: 'Ann'),
            '{"first_name":"Ann","key":"a"}',
        ];
        yield 'a page' => [
            new Page([new UserCreate('a')], 1, 7, null),
            '{"items":[{"key":"a"}],"total_count":7,"page_count":null}',
        ];
        yield 'a credential' => [new Secret('text'), '{"$secret_value":"text"}'];
        yield 'data like a mark' => [(object) ['$int' => '1'], '{"$data":{"$int":"1"}}'];
        yield 'data with a name like a mark, and another name' => [
            (object) ['$int' => '1', 'a' => 1.0],
            '{"$int":"1","a":1.0}',
        ];
    }

    #[Test]
    #[DataProvider('results')]
    public function hasTheNamesOfTheApi(mixed $value, string $json): void
    {
        self::assertSame(
            $json,
            json_encode(Result::of($value), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
        );
    }

    /** @return iterable<string, array{\Throwable, bool, string}> */
    public static function kinds(): iterable
    {
        yield 'refused settings' => [new \InvalidArgumentException('x'), true, 'invalid_config'];
        yield 'a refused value' => [new \InvalidArgumentException('x'), false, 'invalid_argument'];
        yield 'a wrong use' => [new \LogicException('x'), false, 'invalid_argument'];
        yield 'a mistake in the SDK' => [new \TypeError('x'), false, 'other'];
        yield 'a mistake with a class of its own' => [new \DomainException('x'), false, 'other'];
    }

    #[Test]
    #[DataProvider('kinds')]
    public function takesTheKindFromTheClass(\Throwable $error, bool $opening, string $kind): void
    {
        self::assertSame($kind, Result::failure($error, $opening)['kind']);
    }

    #[Test]
    public function showsTheObjectsOfTheSdkOnly(): void
    {
        $user = new CheckUser('ann', email: 'ann@example.com');

        $shown = Result::shown(['text', [$user], new \stdClass(), null]);

        self::assertCount(3, $shown);
        self::assertStringContainsString('object(Permit\CheckUser)', $shown[0]);
        self::assertStringContainsString('Permit\CheckUser Object', $shown[1]);
        self::assertSame((string) $user, $shown[2]);
    }

    #[Test]
    public function readsTheArgumentsOfTheSdkInATrace(): void
    {
        $shown = implode("\n", Result::trace(self::refusal('a text of the test')));

        self::assertStringContainsString('retries is not between 0 and 10.', $shown);
        self::assertStringContainsString('[0] => -7', $shown);
        self::assertStringNotContainsString('a text of the test', $shown);
    }

    private static function refusal(string $secret): \Throwable
    {
        try {
            new RetryPolicy(-7);
        } catch (\InvalidArgumentException $e) {
            return new \RuntimeException('Another error', previous: $e);
        }
        self::fail("Nothing was refused, with {$secret}.");
    }
}
