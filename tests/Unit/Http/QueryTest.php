<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\CheckUser;
use Permit\Internal\Http\Query;
use Permit\Model\SearchOperator;
use Permit\NotSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QueryTest extends TestCase
{
    #[Test]
    public function encodesTheValuesInTheirOrder(): void
    {
        $query = Query::of([
            'search' => 'a&b=c d+e#%2F',
            'unset' => null,
            'empty' => '',
            'role' => ['x', 'a é'],
            'yes' => true,
            'no' => false,
            'page' => 2,
            'wait' => 0.5,
            'a b' => '-._~',
            '12' => "a\nb",
        ]);

        self::assertSame(
            'search=a%26b%3Dc%20d%2Be%23%252F&empty=&role=x&role=a%20%C3%A9&yes=true&no=false'
                . '&page=2&wait=0.5&a%20b=-._~&12=a%0Ab',
            $query->text(),
        );
    }

    #[Test]
    public function isEmptyWithoutValues(): void
    {
        self::assertSame('', Query::of([])->text());
        self::assertSame('', Query::of(['a' => null])->text());
    }

    #[Test]
    public function takesTheValuesOfAFilter(): void
    {
        $query = Query::of([
            'search' => NotSet::Value,
            'search_operator' => SearchOperator::Startswith,
            'roles' => NotSet::Value,
        ]);

        self::assertSame('search_operator=startswith', $query->text());
    }

    #[Test]
    public function addsAnotherQuery(): void
    {
        $query = Query::of(['a' => 1]);

        self::assertSame('a=1&page=2', $query->and(Query::of(['page' => 2]))->text());
        self::assertSame('a=1', $query->and(Query::of([]))->text());
        self::assertSame('a=1', $query->text());
    }

    /** @return iterable<string, array{int|float, string}> */
    public static function numbers(): iterable
    {
        yield 'zero' => [0.0, '0'];
        yield 'minus zero' => [-0.0, '0'];
        yield 'an integer' => [PHP_INT_MAX, '9223372036854775807'];
        yield 'a whole number' => [100.0, '100'];
        yield 'a fraction' => [0.5, '0.5'];
        yield 'below zero' => [-3.25, '-3.25'];
        yield 'the shortest text of a number' => [0.1, '0.1'];
        yield 'all digits of a number' => [0.1 + 0.2, '0.30000000000000004'];
        yield 'a small number' => [1.5e-7, '0.00000015'];
        yield 'a small number below zero' => [-1.0e-5, '-0.00001'];
        yield 'a large number' => [2e23, '200000000000000000000000'];
        yield 'a large number with a fraction' => [1234567890123456.8, '1234567890123456.8'];
        yield 'a large number with many digits' => [1.2345678901234567e19, '12345678901234567000'];
    }

    #[Test]
    #[DataProvider('numbers')]
    public function writesAPlainDecimal(int|float $number, string $expected): void
    {
        self::assertSame($expected, Query::decimal($number));
    }

    #[Test]
    public function doesNotDependOnTheSettingsForNumbers(): void
    {
        $before = [ini_set('precision', '3'), ini_set('serialize_precision', '3')];
        try {
            self::assertSame('a=0.12345', Query::of(['a' => 0.12345])->text());
        } finally {
            ini_set('precision', (string) $before[0]);
            ini_set('serialize_precision', (string) $before[1]);
        }
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refused(): iterable
    {
        yield 'invalid UTF-8' => [['a' => "\xED\xA0\x80"], 'The query a is not valid UTF-8.'];
        yield 'invalid UTF-8 in a list' => [
            ['a' => ['b', "\xFF"]],
            'The query a is not valid UTF-8.',
        ];
        yield 'a name with invalid UTF-8' => [
            ["attr_\xFF" => 'b'],
            'The name of a query parameter is not valid UTF-8.',
        ];
        yield 'no number' => [['a' => NAN], 'A query cannot have a number that is not finite.'];
        yield 'an endless number' => [
            ['a' => -INF],
            'A query cannot have a number that is not finite.',
        ];
        yield 'an empty list' => [['a' => []], 'The query a is an empty list.'];
        yield 'a model in place of its key' => [
            ['a' => (string) new CheckUser('ann')],
            'The query a is the text form of a model. Pass the key that the model has.',
        ];
    }

    /** @param array<string, string|int|float|bool|list<string>|null> $values */
    #[Test]
    #[DataProvider('refused')]
    public function refusesWhatWouldChangeTheRequest(array $values, string $message): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        Query::of($values);
    }
}
