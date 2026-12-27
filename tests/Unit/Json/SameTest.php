<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Json;

use Permit\Internal\Json\Same;
use Permit\ProxyConfigSecret;
use Permit\Secret;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SameTest extends TestCase
{
    /** @return iterable<string, array{mixed, mixed}> */
    public static function equalValues(): iterable
    {
        yield 'texts' => ['a', 'a'];
        yield 'null' => [null, null];
        yield 'names in another order' => [['a' => 1, 'b' => 2], ['b' => 2, 'a' => 1]];
        yield 'objects' => [(object) ['a' => (object) []], (object) ['a' => (object) []]];
        yield 'models' => [new Sample('a', email: null), new Sample('a', email: null)];
        yield 'lists of models' => [[new Sample('a')], [new Sample('a')]];
        yield 'secrets' => [new Secret('a'), new Secret('a')];
        yield 'credentials' => [ProxyConfigSecret::bearer('a'), ProxyConfigSecret::bearer('a')];
        yield 'an enum and its value' => [SampleKind::First, 'first'];
    }

    #[Test]
    #[DataProvider('equalValues')]
    public function findsThatValuesAreEqual(mixed $a, mixed $b): void
    {
        self::assertTrue(Same::values($a, $b));
        self::assertTrue(Same::values($b, $a));
    }

    /** @return iterable<string, array{mixed, mixed}> */
    public static function differentValues(): iterable
    {
        yield 'texts that are equal numbers' => ['1e3', '1000'];
        yield 'a number and its text' => [1, '1'];
        yield 'an integer and a decimal' => [1, 1.0];
        yield 'null and false' => [null, false];
        yield 'null and an empty text' => [null, ''];
        yield 'lists in another order' => [[1, 2], [2, 1]];
        yield 'a list and names that are its numbers' => [['a', 'b'], [1 => 'b', 0 => 'a']];
        yield 'one item more' => [[1], [1, 2]];
        yield 'null and a name that is missing' => [['a' => null], ['b' => null]];
        yield 'an empty list and an empty object' => [[], new \stdClass()];
        yield 'a value deep inside' => [['a' => [['b' => 1]]], ['a' => [['b' => 2]]]];
        yield 'objects' => [(object) ['a' => 1], (object) ['a' => '1']];
        yield 'models' => [new Sample('1e3'), new Sample('1000')];
        yield 'null and a field that is not set' => [new Sample('a', email: null), new Sample('a')];
        yield 'secrets that are equal numbers' => [new Secret('1e3'), new Secret('1000')];
        yield 'credentials' => [ProxyConfigSecret::bearer('a'), ProxyConfigSecret::bearer('b')];
        yield 'a secret and its text' => [new Secret('a'), 'a'];
        yield 'a model and an object' => [new Sample('a'), (object) ['key' => 'a']];
        yield 'enums' => [SampleKind::First, SampleKind::Second];
    }

    #[Test]
    #[DataProvider('differentValues')]
    public function findsThatValuesAreDifferent(mixed $a, mixed $b): void
    {
        self::assertFalse(Same::values($a, $b));
        self::assertFalse(Same::values($b, $a));
    }
}
