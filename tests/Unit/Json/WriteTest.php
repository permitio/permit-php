<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Json;

use Permit\AuthZen\AuthZenSubject;
use Permit\CheckUser;
use Permit\Decision\TenantDetails;
use Permit\Internal\Json\Write;
use Permit\Model;
use Permit\Model\UserUpdate;
use Permit\Model\WebhookUpdate;
use Permit\NotSet;
use Permit\ProxyConfigSecret;
use Permit\Secret;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class WriteTest extends TestCase
{
    private const float TWO_TO_63 = 9223372036854775808.0;
    private const float TWO_TO_64 = 18446744073709551616.0;

    /** @return iterable<string, array{mixed, string}> */
    public static function values(): iterable
    {
        yield 'integers' => [
            [PHP_INT_MIN, 0, PHP_INT_MAX],
            '[-9223372036854775808,0,9223372036854775807]',
        ];
        yield 'numbers' => [[1.0, 0.1, -1.5e-7], '[1.0,0.1,-1.5e-7]'];
        yield 'true, false and null' => [[true, false, null], '[true,false,null]'];
        yield 'text' => ["a\"b\\c/é😀\n\0", '"a\"b\\\\c/é😀\n\u0000"'];
        yield 'line separators' => ["\u{2028}", '"\u2028"'];
        yield 'names' => [['a' => 1, 'b' => ['c' => []]], '{"a":1,"b":{"c":[]}}'];
        yield 'an empty object' => [new \stdClass(), '{}'];
        yield 'an object that looks like a list' => [(object) ['a', 'b'], '{"0":"a","1":"b"}'];
        yield 'an object in a list' => [[(object) ['a' => (object) []]], '[{"a":{}}]'];
        yield 'numbers as names' => [[12 => 'a'], '{"12":"a"}'];
        yield 'a name that starts with NUL' => [["\0a" => 1], '{"\u0000a":1}'];
        yield 'such a name in an object' => [(object) ["\0a" => 1], '{"\u0000a":1}'];
        yield 'an empty name' => [['' => 1], '{"":1}'];
        yield 'an enum' => [['kind' => SampleKind::First], '{"kind":"first"}'];
        yield 'a secret' => [['secret' => new Secret('s3cret')], '{"secret":"s3cret"}'];
        yield 'a credential in headers' => [
            ['secret' => ProxyConfigSecret::headers(['X-Key' => 'k'])],
            '{"secret":{"X-Key":"k"}}',
        ];
    }

    #[Test]
    #[DataProvider('values')]
    public function writesAValueExactly(mixed $value, string $json): void
    {
        self::assertSame($json, Write::encode($value, 'body'));
    }

    #[Test]
    public function writesOnlyTheFieldsThatAreSet(): void
    {
        self::assertSame('{"key":"a"}', Write::encode(new Sample('a'), 'body'));
        self::assertSame(
            '{"email":null,"key":"a"}',
            Write::encode(new Sample('a', email: null), 'body'),
        );
    }

    #[Test]
    public function writesEachKindOfField(): void
    {
        $sample = new Sample(
            'a',
            email: 'a@example.com',
            attributes: [],
            kind: SampleKind::Second,
            secret: new Secret('s3cret'),
            createdAt: new \DateTimeImmutable('2026-01-02T03:04:05.5+01:00'),
            parts: [new Sample('b', attributes: ['x' => 1])],
        );

        self::assertSame(
            '{"attributes":{},"created_at":"2026-01-02T03:04:05.500000+01:00",'
                . '"email":"a@example.com","key":"a","kind":"second",'
                . '"parts":[{"attributes":{"x":1},"key":"b"}],"secret":"s3cret"}',
            Write::encode($sample, 'body'),
        );
    }

    /** @return iterable<string, array{Model}> */
    public static function models(): iterable
    {
        yield 'a model of the API' => [new UserUpdate(email: 'a@example.com')];
        yield 'a model without a value' => [new UserUpdate()];
        yield 'a user of a check' => [new CheckUser('ann')];
        yield 'a part of a decision' => [new TenantDetails('acme', [])];
        yield 'an AuthZEN subject' => [new AuthZenSubject('user', 'ann')];
    }

    /** PHP makes this text of a model if the file of the caller has no strict types. */
    #[Test]
    #[DataProvider('models')]
    public function refusesAModelInPlaceOfAKey(Model $model): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'samples[0].parts[0].key is the text form of a model. Pass the key that the model has.',
        ));

        Write::encode([new Sample('a', parts: [new Sample((string) $model)])], 'samples');
    }

    /** A description can have any text, and so can an attribute. */
    #[Test]
    public function writesOtherTextsThatLookLikeAModel(): void
    {
        $texts = ['Rule{"id":5}', 'Rule{}', 'Permit{}', 'UserUpdate', 'UserUpdate{id}'];
        foreach ($texts as $text) {
            $json = json_encode(['key' => $text], JSON_THROW_ON_ERROR);
            self::assertSame($json, Write::encode(new Sample($text), 'body'));
        }
        $note = (string) new UserUpdate();
        self::assertSame(
            '{"attributes":{"note":"UserUpdate{}"},"key":"a"}',
            Write::encode(new Sample('a', attributes: ['note' => $note]), 'body'),
        );
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function textsOfASecret(): iterable
    {
        $text = (string) new Secret('s3cret');
        yield 'a token' => [ProxyConfigSecret::bearer($text), 'body.secret'];
        yield 'a password' => [ProxyConfigSecret::basic('ann', $text), 'body.secret'];
        yield 'a header' => [
            ProxyConfigSecret::headers(['Authorization' => "Bearer {$text}"]),
            'body.secret.Authorization',
        ];
        yield 'the token of a webhook' => [
            new WebhookUpdate('https://hook.example', new Secret($text)),
            'body.secret.bearer_token',
        ];
    }

    /** PHP makes this text of a Secret if the file of the caller has no strict types. */
    #[Test]
    #[DataProvider('textsOfASecret')]
    public function refusesTheTextFormOfASecret(mixed $value, string $place): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            "{$place} has the text form of a Secret. Pass what its method reveal() returns.",
        ));

        Write::encode(['secret' => $value], 'body');
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function valuesWithoutAForm(): iterable
    {
        yield 'invalid UTF-8' => [['a' => "\xC3\x28"], 'user.a is not valid UTF-8.'];
        yield 'a surrogate' => [['a' => ["\xED\xA0\x80"]], 'user.a[0] is not valid UTF-8.'];
        yield 'a name with invalid UTF-8' => [
            ['a' => ["\xFF" => 1]],
            'user.a has a name that is not valid UTF-8.',
        ];
        yield 'a secret with invalid UTF-8' => [
            ['a' => new Secret("\xFF")],
            'user.a is not valid UTF-8.',
        ];
        yield 'NaN' => [['a' => NAN], 'user.a is not a finite number.'];
        yield 'an infinity' => [['a' => -INF], 'user.a is not a finite number.'];
        yield 'a time' => [
            ['a' => new \DateTimeImmutable('@0')],
            'user.a has the type DateTimeImmutable, which JSON has no form for.',
        ];
        yield 'a closure' => [
            ['a' => static fn(): int => 1],
            'user.a has the type Closure, which JSON has no form for.',
        ];
        yield 'an object with its own JSON form' => [
            ['a' => new \ArrayObject()],
            'user.a has the type ArrayObject, which JSON has no form for.',
        ];
        yield 'a mark that belongs to a model' => [
            ['a' => [NotSet::Value]],
            'user.a[0] has the type Permit\NotSet, which JSON has no form for.',
        ];
        yield 'a value behind a name with other characters' => [
            ['a' => ["x\ny" => ['b' => NAN]]],
            'user.a.*.b is not a finite number.',
        ];
        yield 'a value behind a long name' => [
            ['a' => [str_repeat('n', 65) => NAN]],
            'user.a.* is not a finite number.',
        ];
        yield 'a value in a model' => [
            new Sample('k', parts: [new Sample('k', attributes: ['x' => NAN])]),
            'user.parts[0].attributes.x is not a finite number.',
        ];
    }

    #[Test]
    #[DataProvider('valuesWithoutAForm')]
    public function refusesAValueThatJsonHasNoFormFor(mixed $value, string $message): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        Write::encode($value, 'user');
    }

    #[Test]
    public function refusesAResource(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'user.a has the type resource (stream), which JSON has no form for.',
        ));

        Write::encode(['a' => STDERR], 'user');
    }

    /** @return iterable<string, array{float}> */
    public static function numbersThatCannotBeStored(): iterable
    {
        yield '-2^63' => [-self::TWO_TO_63];
        yield '2^64' => [self::TWO_TO_64];
        yield '1e20' => [1e20];
        yield 'the largest' => [PHP_FLOAT_MAX];
        yield 'the smallest' => [-PHP_FLOAT_MAX];
    }

    #[Test]
    #[DataProvider('numbersThatCannotBeStored')]
    public function refusesANumberThatTheApiCannotStore(float $number): void
    {
        self::assertSame(
            json_encode([$number], JSON_PRESERVE_ZERO_FRACTION),
            Write::encode([$number], 'user', anyNumber: true),
        );

        $this->expectExceptionObject(new \InvalidArgumentException(
            'user.n is a number outside -2^63 to 2^64-1. Send a larger number as text.',
        ));

        Write::encode(['n' => $number], 'user');
    }

    /** @return iterable<string, array{float}> */
    public static function numbersThatCanBeStored(): iterable
    {
        yield 'the first above -2^63' => [-9223372036854774784.0];
        yield 'the last below 2^64' => [18446744073709549568.0];
        yield '1.5e19' => [1.5e19];
        yield 'the smallest above zero' => [5e-324];
    }

    #[Test]
    #[DataProvider('numbersThatCanBeStored')]
    public function writesANumberThatTheApiCanStore(float $number): void
    {
        self::assertSame($number, json_decode(Write::encode($number, 'user')));
    }

    #[Test]
    public function refusesNotANumberAlsoWhereAnyNumberIsAllowed(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'context.n is not a finite number.',
        ));

        Write::encode(['n' => NAN], 'context', anyNumber: true);
    }

    #[Test]
    public function takes200Levels(): void
    {
        $json = Write::encode(self::nested(200), 'user');

        self::assertSame(str_repeat('[', 200) . '1' . str_repeat(']', 200), $json);
        self::assertSame(
            str_repeat('[', 201) . str_repeat(']', 201),
            Write::encode(self::nested(200, []), 'user'),
        );
    }

    #[Test]
    public function refusesMoreThan200Levels(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'user' . str_repeat('[0]', 64) . '[... has more than 200 levels.',
        ));

        Write::encode(self::nested(201), 'user');
    }

    #[Test]
    public function refusesAnArrayThatHoldsItself(): void
    {
        $array = [];
        $array['self'] = &$array;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('has more than 200 levels.');

        Write::encode($array, 'user');
    }

    #[Test]
    public function returnsAMapAsAnObject(): void
    {
        self::assertEquals(new \stdClass(), Write::map('attributes', []));
        self::assertEquals((object) ['a' => 1], Write::map('attributes', ['a' => 1]));
        self::assertNull(Write::map('attributes', null));
        self::assertSame(NotSet::Value, Write::map('attributes', NotSet::Value));
    }

    #[Test]
    public function refusesAListWhereNamesAreNeeded(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'attributes is a list. Give each value a name.',
        ));

        Write::map('attributes', ['a', 'b']);
    }

    #[Test]
    public function returnsAMapOfAReplyWithAnyNames(): void
    {
        self::assertEquals((object) ['a', 'b'], Write::object(['a', 'b']));
        self::assertEquals(new \stdClass(), Write::object([]));
        self::assertNull(Write::object(null));
    }

    #[Test]
    public function leavesOutAnEmptyMap(): void
    {
        self::assertSame(NotSet::Value, Write::unlessEmpty([]));
        self::assertSame('{"0":null}', json_encode(Write::unlessEmpty([null])));
    }

    #[Test]
    public function returnsAList(): void
    {
        self::assertSame(['a', 'b'], Write::list('users', ['a', 'b']));
        self::assertSame([], Write::list('users', []));
        self::assertNull(Write::list('users', null));
        self::assertSame(NotSet::Value, Write::list('users', NotSet::Value));
    }

    #[Test]
    public function refusesNamesWhereAListIsNeeded(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'users is not a list, because its keys are not 0, 1, 2. Use array_values().',
        ));

        Write::list('users', [1 => 'a']);
    }

    #[Test]
    public function returnsAKeyThatSaysSomething(): void
    {
        self::assertSame('acme', Write::filled('tenant', 'acme'));
        self::assertNull(Write::filled('tenant', null));
        self::assertSame(NotSet::Value, Write::filled('tenant', NotSet::Value));
        self::assertSame('doc-1', Write::filledOrNull('resourceInstanceId', 'doc-1'));
        self::assertNull(Write::filledOrNull('resourceInstanceId', NotSet::Value));
    }

    /** @return iterable<string, array{string, string}> */
    public static function keysOfNothing(): iterable
    {
        yield 'an empty text' => ['', 'tenant is blank. Give its key or ID.'];
        yield 'spaces' => ["\t \n", 'tenant is blank. Give its key or ID.'];
        yield 'a no-break space' => ["\u{A0}", 'tenant is blank. Give its key or ID.'];
        yield 'a text that is not valid' => ["\xFF", 'tenant is not valid UTF-8.'];
    }

    #[Test]
    #[DataProvider('keysOfNothing')]
    public function refusesAKeyThatNamesNothing(string $key, string $message): void
    {
        foreach ([Write::filled(...), Write::filledOrNull(...)] as $write) {
            try {
                $write('tenant', $key);
                self::fail('The key was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
    }

    #[Test]
    public function asksForAFieldThatNullClears(): void
    {
        Write::decided('UserInviteUpdate', 'key', null);
        Write::decided('UserInviteUpdate', 'key', 'a');

        $this->expectExceptionObject(new \InvalidArgumentException(
            'UserInviteUpdate needs key. Give a value, or null to clear it.',
        ));

        Write::decided('UserInviteUpdate', 'key', NotSet::Value);
    }

    #[Test]
    public function keepsTheBodyOutOfTheTrace(): void
    {
        $body = ['a' => [Values::SECRET, "\xFF"]];
        $traces = [
            Values::trace(static fn(): string => Write::encode($body, 'user')),
            Values::trace(static fn(): mixed => Write::map('attributes', [Values::SECRET])),
            Values::trace(static fn(): mixed => Write::list('users', ['a' => Values::SECRET])),
        ];

        self::assertStringNotContainsString(Values::SECRET, implode('', $traces));
    }

    private static function nested(int $levels, mixed $value = 1): mixed
    {
        for ($level = 0; $level < $levels; ++$level) {
            $value = [$value];
        }

        return $value;
    }
}
