<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Internal\AttributeFilters;
use Permit\NotSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AttributeFiltersTest extends TestCase
{
    /** @return iterable<string, array{string|int|float|bool, string}> */
    public static function values(): iterable
    {
        yield 'a text' => ['a&b', 'a%26b'];
        yield 'an empty text' => ['', ''];
        yield 'true' => [true, 'true'];
        yield 'false' => [false, 'false'];
        yield 'an integer' => [PHP_INT_MIN, '-9223372036854775808'];
        yield 'a whole decimal' => [1.0, '1.0'];
        yield 'zero' => [0.0, '0.0'];
        yield 'minus zero' => [-0.0, '0.0'];
        yield 'a fraction' => [-0.1, '-0.1'];
        yield 'all digits' => [0.1 + 0.2, '0.30000000000000004'];
        yield 'a small decimal' => [1e-7, '0.0000001'];
        yield 'below the limit' => [9999999999999998.0, '9999999999999998.0'];
        yield 'the limit' => [1e16, '10000000000000000'];
        yield 'below zero' => [-1e16, '-10000000000000000'];
        yield 'above the limit' => [1.5e300, '15' . str_repeat('0', 299)];
    }

    #[Test]
    #[DataProvider('values')]
    public function writesAValueAsTheApiStoresIt(string|int|float|bool $value, string $text): void
    {
        self::assertSame("attr_tier={$text}", AttributeFilters::query(['tier' => $value])->text());
    }

    #[Test]
    public function sendsEachAttribute(): void
    {
        self::assertSame('', AttributeFilters::query(NotSet::Value)->text());
        self::assertSame(
            'attr_a%20b=1&attr_12=x',
            AttributeFilters::query(['a b' => 1, '12' => 'x'])->text(),
        );
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function refused(): iterable
    {
        yield 'no attribute' => [
            [],
            'attributes is empty, which names nothing to look for. Leave it out to get all.',
        ];
        yield 'a blank name' => [[' ' => 'x'], 'The name of an attribute is blank.'];
        $type = 'attributes.a is a value of the type %s, and not a text, a number or a boolean.';
        yield 'null' => [['a' => null], \sprintf($type, 'null')];
        yield 'a list' => [['a' => ['x']], \sprintf($type, 'array')];
        yield 'an endless number' => [['a' => INF], 'attributes.a is not a finite number.'];
        yield 'no number' => [['a' => NAN], 'attributes.a is not a finite number.'];
        yield 'invalid UTF-8' => [['a' => "\xFF"], 'attributes.a is not valid UTF-8.'];
        yield 'a name of digits' => [['12' => NAN], 'attributes[12] is not a finite number.'];
        $name = "a\n[error] b\x1B[31m";
        $type = str_replace('attributes.a', 'attributes.*', $type);
        yield 'null under a name of two lines' => [[$name => null], \sprintf($type, 'null')];
        yield 'no number under a name of two lines' => [
            [$name => NAN],
            'attributes.* is not a finite number.',
        ];
        yield 'invalid UTF-8 under a name of two lines' => [
            [$name => "\xFF"],
            'attributes.* is not valid UTF-8.',
        ];
    }

    /** @param array<array-key, mixed> $attributes */
    #[Test]
    #[DataProvider('refused')]
    public function refusesAnythingElse(array $attributes, string $message): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        AttributeFilters::query($attributes);
    }
}
