<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\AuthZen\AuthZenEvaluation;
use Permit\AuthZen\AuthZenResource;
use Permit\AuthZen\AuthZenSubject;
use Permit\CheckRequest;
use Permit\CheckResource;
use Permit\CheckUser;
use Permit\Model;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CheckInputTest extends TestCase
{
    private const string PERSONAL = 'canary@example.com';

    #[Test]
    public function readsAResourceFromAText(): void
    {
        $type = CheckResource::of('document');
        $object = CheckResource::of('document:a:b/c ');

        self::assertSame(['document', null], [$type->type, $type->key]);
        self::assertSame(['document', 'a:b/c '], [$object->type, $object->key]);
        self::assertNull($object->tenant);
        self::assertTrue($object->equals(new CheckResource('document', 'a:b/c ')));
    }

    #[Test]
    public function takesTheShortFormsInARequest(): void
    {
        $short = new CheckRequest('ann', 'read', 'document:budget');
        $long = new CheckRequest(
            new CheckUser('ann'),
            'read',
            new CheckResource('document', 'budget'),
        );

        self::assertSame('ann', $short->user->key);
        self::assertSame('budget', $short->resource->key);
        self::assertTrue($short->equals($long));
        self::assertFalse($short->equals(new CheckRequest('ann', 'read', 'document')));
    }

    /** @return iterable<string, array{\Closure(string): mixed, string}> */
    public static function keys(): iterable
    {
        $subject = new AuthZenSubject('user', 'ann');
        $resource = new AuthZenResource('document');

        yield 'the key of a user' => [
            static fn(string $text): mixed => new CheckUser($text),
            'user key',
        ];
        yield 'the user of a request' => [
            static fn(string $text): mixed => new CheckRequest($text, 'read', 'document'),
            'user key',
        ];
        yield 'an action' => [
            static fn(string $text): mixed => new CheckRequest('ann', $text, 'document'),
            'action',
        ];
        yield 'the resource of a request' => [
            static fn(string $text): mixed => new CheckRequest('ann', 'read', $text),
            'resource type',
        ];
        yield 'a resource type' => [
            static fn(string $text): mixed => new CheckResource($text, 'budget'),
            'resource type',
        ];
        yield 'a resource key' => [
            static fn(string $text): mixed => new CheckResource('document', $text),
            'resource key',
        ];
        yield 'a resource key after the colon' => [
            static fn(string $text): mixed => CheckResource::of("document:{$text}"),
            'resource key',
        ];
        yield 'a tenant' => [
            static fn(string $text): mixed => new CheckResource('document', tenant: $text),
            'tenant',
        ];
        yield 'a subject type' => [
            static fn(string $text): mixed => new AuthZenSubject($text, 'ann'),
            'subject type',
        ];
        yield 'a subject ID' => [
            static fn(string $text): mixed => new AuthZenSubject('user', $text),
            'subject ID',
        ];
        yield 'a resource type of AuthZEN' => [
            static fn(string $text): mixed => new AuthZenResource($text),
            'resource type',
        ];
        yield 'a resource ID' => [
            static fn(string $text): mixed => new AuthZenResource('document', $text),
            'resource ID',
        ];
        yield 'a tenant of AuthZEN' => [
            static fn(string $text): mixed => new AuthZenResource('document', tenant: $text),
            'tenant',
        ];
        yield 'an action of AuthZEN' => [
            static fn(string $text): mixed => new AuthZenEvaluation($subject, $text, $resource),
            'action',
        ];
    }

    /** @param \Closure(string): mixed $create */
    #[Test]
    #[DataProvider('keys')]
    public function refusesATextThatNamesNothing(\Closure $create, string $name): void
    {
        foreach (['', ' ', "\t\n", "\u{A0}"] as $blank) {
            $refused = self::refused(static fn(): mixed => $create($blank));
            self::assertSame("{$name} is blank.", $refused);
        }
        self::assertSame(
            "{$name} is not valid UTF-8.",
            self::refused(static fn(): mixed => $create("ann\xFF")),
        );
    }

    /** @param \Closure(string): mixed $create */
    #[Test]
    #[DataProvider('keys')]
    public function refusesTheTextFormOfAModel(\Closure $create, string $name): void
    {
        $user = new CheckUser('ann', email: self::PERSONAL);

        self::assertSame(
            "{$name} is the text form of a model. Pass the key that the model has.",
            self::refused(static fn(): mixed => $create((string) $user)),
        );
    }

    #[Test]
    public function refusesATypeWithAColon(): void
    {
        self::assertSame(
            'The resource type has a colon. Give the key as its own argument, or use'
                . ' CheckResource::of() for a text such as document:budget.',
            self::refused(static fn(): mixed => new CheckResource('document:budget')),
        );
        self::assertSame(
            'The resource type has a colon. Give the ID as its own argument.',
            self::refused(static fn(): mixed => new AuthZenResource('document:budget')),
        );
    }

    /** @return iterable<string, array{\Closure(): mixed}> */
    public static function nulls(): iterable
    {
        // @phpstan-ignore argument.type (Null has to be refused. It would mean the whole type.)
        yield 'a key' => [static fn(): mixed => new CheckResource('document', null)];
        // @phpstan-ignore argument.type (Null has to be refused. It would mean the default tenant.)
        yield 'a tenant' => [static fn(): mixed => new CheckResource('document', tenant: null)];
        // @phpstan-ignore argument.type (Null has to be refused. It would mean the whole type.)
        yield 'an ID' => [static fn(): mixed => new AuthZenResource('document', null)];
        yield 'a tenant of AuthZEN' => [
            // @phpstan-ignore argument.type (Null has to be refused. It would mean no tenant.)
            static fn(): mixed => new AuthZenResource('document', tenant: null),
        ];
    }

    /** @param \Closure(): mixed $create */
    #[Test]
    #[DataProvider('nulls')]
    public function refusesNullForWhatNarrowsAQuestion(\Closure $create): void
    {
        $this->expectException(\TypeError::class);

        $create();
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function lists(): iterable
    {
        // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
        yield 'a user' => [static fn(): mixed => new CheckUser('ann', ['a']), 'user attributes'];
        yield 'a resource' => [
            // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
            static fn(): mixed => new CheckResource('document', attributes: ['a']),
            'resource attributes',
        ];
        yield 'the context of a resource' => [
            // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
            static fn(): mixed => new CheckResource('document', context: ['a']),
            'resource context',
        ];
        yield 'the context of a request' => [
            // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
            static fn(): mixed => new CheckRequest('ann', 'read', 'document', ['a']),
            'context',
        ];
    }

    /** @param \Closure(): mixed $create */
    #[Test]
    #[DataProvider('lists')]
    public function refusesValuesWithoutNames(\Closure $create, string $name): void
    {
        self::assertSame("{$name} is a list. Give each value a name.", self::refused($create));
    }

    /** @return iterable<array{string}> */
    public static function maps(): iterable
    {
        yield ['the attributes of a user'];
        yield ['the attributes of a resource'];
        yield ['the context of a resource'];
        yield ['the context of a request'];
        yield ['the properties of a subject'];
        yield ['the properties of a resource'];
        yield ['the context of an evaluation'];
    }

    #[Test]
    #[DataProvider('maps')]
    public function keepsItsValuesWhenTheApplicationChangesItsOwn(string $where): void
    {
        $plan = (object) ['name' => 'free', 'limits' => (object) ['max' => 1]];
        $level = 1;
        $map = ['plans' => [$plan], 'level' => &$level, 'empty' => new \stdClass()];
        $input = self::with($where, $map);
        $before = (string) json_encode($input);

        [$plan->name, $plan->limits->max, $level] = ['paid', 5, 2];

        self::assertStringContainsString(
            '{"plans":[{"name":"free","limits":{"max":1}}],"level":1,"empty":{}}',
            $before,
        );
        self::assertSame($before, json_encode($input));
    }

    #[Test]
    #[DataProvider('maps')]
    public function refusesAnObjectThatHoldsItself(string $where): void
    {
        $node = new \stdClass();
        [$node->left, $node->right] = [$node, $node];

        self::assertStringEndsWith(
            ' has more than 200 levels.',
            self::refused(static fn(): mixed => self::with($where, ['node' => $node])),
        );
    }

    #[Test]
    public function refusesATenantAmongTheProperties(): void
    {
        self::assertSame(
            'The properties have a tenant. Leave it out, and give the tenant as its own argument.',
            self::refused(static fn(): mixed => new AuthZenResource(
                'document',
                properties: ['tenant' => null],
            )),
        );
    }

    #[Test]
    public function writesWhatIsSetWithTheNamesOfTheApi(): void
    {
        $user = new CheckUser('ann', ['level' => 3], 'a@example.com', 'Ann', 'Lee');
        $resource = new CheckResource('document', 'budget', 'acme', ['x' => null], ['ip' => '1']);

        self::assertSame('{"key":"ann"}', json_encode(new CheckUser('ann')));
        self::assertSame('{"type":"document"}', json_encode(new CheckResource('document')));
        self::assertJsonStringEqualsJsonString(
            '{"user":{"key":"ann","attributes":{"level":3},"email":"a@example.com",'
                . '"first_name":"Ann","last_name":"Lee"},"action":"read",'
                . '"resource":{"type":"document","key":"budget","tenant":"acme",'
                . '"attributes":{"x":null},"context":{"ip":"1"}},"context":{"a":{}}}',
            (string) json_encode(
                new CheckRequest($user, 'read', $resource, ['a' => new \stdClass()]),
            ),
        );
    }

    #[Test]
    public function writesTheTenantOfAuthZenAsAProperty(): void
    {
        $resource = new AuthZenResource('document', 'budget', 'acme', ['title' => 'Budget']);
        $question = new AuthZenEvaluation(new AuthZenSubject('user', 'ann'), 'read', $resource);

        self::assertJsonStringEqualsJsonString(
            '{"subject":{"type":"user","id":"ann"},"action":{"name":"read"},"resource":{'
                . '"type":"document","id":"budget",'
                . '"properties":{"tenant":"acme","title":"Budget"}}}',
            (string) json_encode($question),
        );
        self::assertSame(['title' => 'Budget'], $resource->properties);
    }

    /** @return iterable<string, array{Model, string}> */
    public static function personal(): iterable
    {
        $data = ['a' => self::PERSONAL];
        $user = new CheckUser('ann', $data, self::PERSONAL, self::PERSONAL, self::PERSONAL);
        $subject = new AuthZenSubject('user', 'ann', $data);
        $resource = new AuthZenResource('a', 'b', 'c', $data);

        yield 'a request' => [
            new CheckRequest($user, 'read', new CheckResource('a', 'b', 'c', $data, $data), $data),
            'CheckRequest{"user":{"key":"ann","attributes":"[REDACTED]","email":"[REDACTED]",'
                . '"firstName":"[REDACTED]","lastName":"[REDACTED]"},"resource":{"type":"a",'
                . '"key":"b","tenant":"c","attributes":"[REDACTED]","context":"[REDACTED]"},'
                . '"action":"read","context":"[REDACTED]"}',
        ];
        yield 'an evaluation' => [
            new AuthZenEvaluation($subject, 'read', $resource, $data),
            'AuthZenEvaluation{"subject":{"type":"user","id":"ann","properties":"[REDACTED]"},'
                . '"action":"read","resource":{"type":"a","id":"b","tenant":"c",'
                . '"properties":"[REDACTED]"},"context":"[REDACTED]"}',
        ];
    }

    #[Test]
    #[DataProvider('personal')]
    public function hidesPersonalDataInItsTextAndInADump(Model $input, string $text): void
    {
        $forms = Values::forms($input);

        self::assertSame($text, (string) $input);
        foreach (['text', 'var_dump', 'print_r', 'debug_zval_dump'] as $form) {
            self::assertStringNotContainsString(self::PERSONAL, $forms[$form], $form);
        }
    }

    #[Test]
    public function keepsPersonalDataOutOfATrace(): void
    {
        $data = ['a' => self::PERSONAL];
        $creates = [
            static fn(): mixed => new CheckUser('', $data, self::PERSONAL, self::PERSONAL),
            static fn(): mixed => new CheckUser('', lastName: self::PERSONAL),
            static fn(): mixed => new CheckResource('', attributes: $data, context: $data),
            static fn(): mixed => new CheckRequest('', 'read', 'document', $data),
            static fn(): mixed => new AuthZenSubject('', 'ann', $data),
            static fn(): mixed => new AuthZenResource('', properties: $data),
            static fn(): mixed => new AuthZenEvaluation(
                new AuthZenSubject('user', 'ann'),
                '',
                new AuthZenResource('document'),
                $data,
            ),
        ];
        foreach ($creates as $create) {
            self::assertStringNotContainsString(self::PERSONAL, Values::trace($create));
        }
    }

    /** @param array<string, mixed> $map */
    private static function with(string $where, array $map): Model
    {
        $subject = new AuthZenSubject('user', 'ann');
        $resource = new AuthZenResource('document');

        return match ($where) {
            'the attributes of a user' => new CheckUser('ann', $map),
            'the attributes of a resource' => new CheckResource('document', attributes: $map),
            'the context of a resource' => new CheckResource('document', context: $map),
            'the context of a request' => new CheckRequest('ann', 'read', 'document', $map),
            'the properties of a subject' => new AuthZenSubject('user', 'ann', $map),
            'the properties of a resource' => new AuthZenResource('document', properties: $map),
            'the context of an evaluation'
                => new AuthZenEvaluation($subject, 'read', $resource, $map),
            default => throw new \LogicException($where),
        };
    }

    /** @param \Closure(): mixed $create */
    private static function refused(\Closure $create): string
    {
        try {
            $create();
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }
        self::fail('Nothing was refused.');
    }
}
