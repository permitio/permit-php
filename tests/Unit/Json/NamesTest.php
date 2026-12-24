<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Json;

use Permit\Internal\Json\InvalidReply;
use Permit\Internal\Json\Names;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NamesTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function namesThatAreThereTwice(): iterable
    {
        yield 'plain' => ['{"allow":false,"allow":true}'];
        yield 'the same value' => ['{"allow":true,"allow":true}'];
        yield 'escaped' => ['{"allow":false,"\u0061llow":true}'];
        yield 'spaces before the colon' => ["{\"allow\"  \n:false , \"allow\"\t\r: true}"];
        yield 'a number as the name' => ['{"12":1,"12":2}'];
        yield 'an empty name' => ['{"":1,"":2}'];
        yield 'a quote in the name' => ['{"a\"":1,"a\"":2}'];
        yield 'a backslash at the end of the name' => ['{"a\\\\":1,"a\\\\":2}'];
        yield 'in a list' => [
            '{"allow":[{"allow":true},{"allow":true,"x":{},"allow":false}]}',
        ];
        yield 'after an object with braces in a text' => [
            '{"allow":true,"x":{"y":{"z":"}"}},"allow":false}',
        ];
    }

    #[Test]
    #[DataProvider('namesThatAreThereTwice')]
    public function findsANameThatOneObjectHasTwice(string $json): void
    {
        self::assertTrue(Names::twice($json));
    }

    /** @return iterable<string, array{string}> */
    public static function namesThatAreThereOnce(): iterable
    {
        yield 'the same name in several objects' => [
            '{"allow":{"allow":1},"b":[{"allow":1},{"allow":2}]}',
        ];
        yield 'texts that look like names' => [
            '{"a":"b","c":"\"a\":1,\"a\":","d":"{\"a\":"}',
        ];
        yield 'a name and an equal value' => ["{\"a\":\"a\"} \n"];
        yield 'another case' => ['{"allow":1,"Allow":2}'];
        yield 'numbers that are equal and texts that are not' => ['{"1":1,"01":2,"1.0":3,"1e0":4}'];
        yield 'a text alone' => ['"a"'];
        yield 'a number alone' => ['1'];
        yield 'a list of equal texts' => ['["a","a"]'];
        yield 'an empty object' => ['{}'];
    }

    #[Test]
    #[DataProvider('namesThatAreThereOnce')]
    public function findsNothingElse(string $json): void
    {
        self::assertFalse(Names::twice($json));
    }

    /** @return iterable<string, array{string, int}> */
    public static function longTexts(): iterable
    {
        yield 'letters' => ['a', 5_000_000];
        yield 'escapes' => ['\n', 2_500_000];
        yield 'letters and escapes' => ['a\n', 1_700_000];
        yield 'escaped letters' => ['\u00e9', 850_000];
        yield 'escaped quotes' => ['\"', 2_500_000];
        yield 'braces' => ['{}', 2_500_000];
    }

    #[Test]
    #[DataProvider('longTexts')]
    public function findsASecondNameBehindFiveMegabytes(string $part, int $times): void
    {
        $long = str_repeat($part, $times);

        self::assertTrue(Names::twice("{\"allow\":false,\"debug\":\"{$long}\",\"allow\":true}"));
        self::assertTrue(Names::twice("{\"{$long}\":1,\"{$long}\":2}"));
        self::assertFalse(Names::twice("{\"allow\":false,\"debug\":\"{$long}\",\"b\":true}"));
    }

    /** @return iterable<string, array{string}> */
    public static function textsWithoutAnEnd(): iterable
    {
        yield 'an object that does not end' => ['{"a":1'];
        yield 'an object that did not start' => ['}'];
        yield 'a text that does not end' => ['{"a'];
        yield 'an escape that does not end' => ['{"a\\'];
        yield 'an escape that does not exist' => ['{"a\q":1}'];
    }

    #[Test]
    #[DataProvider('textsWithoutAnEnd')]
    public function throwsInPlaceOfAnAnswerAboutAPart(string $json): void
    {
        $this->expectException(InvalidReply::class);

        Names::twice($json);
    }
}
