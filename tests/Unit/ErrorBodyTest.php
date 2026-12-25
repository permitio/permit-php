<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Exception\FieldError;
use Permit\Internal\ErrorBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ErrorBodyTest extends TestCase
{
    #[Test]
    public function readsAnErrorOfTheApi(): void
    {
        $error = ErrorBody::parse(
            '{"id":"request-1","title":"The title","error_code":"NOT_FOUND",'
                . '"message":"No such user","support_link":"https://example.com",'
                . '"additional_info":null}',
        );

        self::assertSame('request-1', $error->id);
        self::assertSame('The title', $error->title);
        self::assertSame('NOT_FOUND', $error->code);
        self::assertSame('No such user', $error->message);
        self::assertSame([], $error->fields);
        self::assertNull($error->additionalInfo);
        self::assertFalse($error->isUnknownPath);
    }

    /** @return iterable<string, array{string, string|null, list<FieldError>}> */
    public static function details(): iterable
    {
        yield 'a text' => ['{"detail":"You may not"}', 'You may not', []];
        yield 'a text and a message' => ['{"detail":"b","message":"a"}', 'a', []];
        yield 'an error' => ['{"detail":{"error":"Is built in","token":"x"}}', 'Is built in', []];
        yield 'a number' => ['{"detail":5}', null, []];
        yield 'fields' => [
            '{"detail":[{"loc":["body",0,"email"],"msg":"not valid","type":"value_error",'
                . '"input":"x"},{"loc":["body"],"msg":"too long"}]}',
            null,
            [
                new FieldError('body.0.email', 'not valid', 'value_error'),
                new FieldError('body', 'too long', null),
            ],
        ];
        yield 'fields without a message, or that are no objects' => [
            '{"detail":[null,1,"a",[],{"loc":"b"},{"msg":1,"loc":["c"]}]}',
            null,
            [],
        ];
        yield 'a place that is no list' => [
            '{"detail":[{"loc":"body","msg":"a"}]}',
            null,
            [new FieldError('', 'a', null)],
        ];
        yield 'a place with other values' => [
            '{"detail":[{"loc":["body",null,{},["x"],1.5,18446744073709551616,"a"],"msg":"b"}]}',
            null,
            [new FieldError('body.18446744073709551616.a', 'b', null)],
        ];
        yield 'named errors' => [
            '{"detail":{"errors":{"error-0":{"message":"required","location":["conditions",0]},'
                . '"other":{"message":"private"},"error-1":"private"}}}',
            null,
            [new FieldError('conditions.0', 'required', null)],
        ];
        yield 'a list of errors' => [
            '{"detail":{"errors":[{"message":"required","location":["a"],"code":"missing"}]}}',
            null,
            [new FieldError('a', 'required', 'missing')],
        ];
        yield 'reports' => [
            '{"message":"m","additional_info":{"reports":[{"code":"UNDECLARED","message":"no such",'
                . '"reference":"subject.agee","surface":null}]}}',
            'm',
            [new FieldError('subject.agee', 'no such', 'UNDECLARED')],
        ];
        $entry = '{"loc":["body"],"msg":"too long"}';
        $forms = ['a list' => "[{$entry}]", 'an object' => "{\"error-0\":{$entry}}"];
        foreach (['detail', 'additional_info'] as $place) {
            foreach (['error', 'errors', 'reports'] as $name) {
                foreach ($forms as $form => $entries) {
                    yield "{$form} in {$place}.{$name}" => [
                        "{\"{$place}\":{\"{$name}\":{$entries}}}",
                        null,
                        [new FieldError('body', 'too long', null)],
                    ];
                }
            }
        }
        yield 'a text and entries' => [
            "{\"detail\":{\"error\":\"Not valid\",\"errors\":[{$entry}]}}",
            'Not valid',
            [new FieldError('body', 'too long', null)],
        ];
        yield 'a text in the additional information' => [
            '{"title":"t","additional_info":{"error":"private"}}',
            null,
            [],
        ];
    }

    /** @param list<FieldError> $fields */
    #[Test]
    #[DataProvider('details')]
    public function readsTheDetail(string $body, ?string $message, array $fields): void
    {
        $error = ErrorBody::parse($body);

        self::assertSame($message, $error->message);
        self::assertEquals($fields, $error->fields);
    }

    /** @return iterable<string, array{string}> */
    public static function otherBodies(): iterable
    {
        yield 'nothing' => [''];
        yield 'a page' => ['<html>private</html>'];
        yield 'null' => ['null'];
        yield 'a text' => ['"private"'];
        yield 'a list' => ['["private"]'];
        yield 'a part of an object' => ['{"message":"private"'];
        yield 'invalid UTF-8' => ["{\"message\":\"private \xFF\"}"];
        yield 'a name that PHP cannot hold' => ['{"\u0000a":1,"message":"private"}'];
        yield 'other types' => [
            '{"id":1,"error_code":[],"message":{"a":"b"},"title":true,"detail":null}',
        ];
        yield 'too many levels' => ['{"a":' . str_repeat('[', 600) . str_repeat(']', 600) . '}'];
    }

    #[Test]
    #[DataProvider('otherBodies')]
    public function findsNothingInAnotherBody(string $body): void
    {
        self::assertEquals(ErrorBody::parse('{}'), ErrorBody::parse($body));
        self::assertNull(ErrorBody::parse($body)->message);
        self::assertNull(ErrorBody::parse($body)->id);
    }

    #[Test]
    public function knowsTheAnswerForAPathWithoutARoute(): void
    {
        self::assertTrue(ErrorBody::parse('{"detail":"Not Found"}')->isUnknownPath);
        self::assertFalse(ErrorBody::parse('{"detail":"not found"}')->isUnknownPath);
        self::assertFalse(ErrorBody::parse('{"detail":"Not Found","id":"1"}')->isUnknownPath);
        self::assertFalse(ErrorBody::parse('{"message":"Not Found"}')->isUnknownPath);
    }

    #[Test]
    public function keepsTheAdditionalInformation(): void
    {
        $error = ErrorBody::parse(
            '{"additional_info":{"n":9007199254740993,"big":18446744073709551616,"none":{},'
                . '"list":[1],"in":{"a":null}}}',
        );

        self::assertEquals([
            'n' => 9007199254740993,
            'big' => '18446744073709551616',
            'none' => new \stdClass(),
            'list' => [1],
            'in' => ['a' => null],
        ], $error->additionalInfo);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function limits(): iterable
    {
        yield 'a list' => ['[1]', false];
        yield 'a text' => ['"a"', false];
        yield 'an empty object' => ['{}', true];
        yield 'a long text' => ['{"a":"' . str_repeat('x', 63_000) . '"}', true];
        yield 'a text that is too long' => ['{"a":"' . str_repeat('x', 64_000) . '"}', false];
        yield '50 levels' => ['{"a":' . str_repeat('[', 49) . str_repeat(']', 49) . '}', true];
        yield '51 levels' => ['{"a":' . str_repeat('[', 50) . str_repeat(']', 50) . '}', false];
    }

    #[Test]
    #[DataProvider('limits')]
    public function limitsTheAdditionalInformation(string $info, bool $kept): void
    {
        $error = ErrorBody::parse('{"message":"m","additional_info":' . $info . '}');

        self::assertSame('m', $error->message);
        self::assertSame($kept, $error->additionalInfo !== null);
    }
}
