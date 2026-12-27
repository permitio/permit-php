<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\CheckUser;
use Permit\Internal\Arguments;
use Permit\Model;
use Permit\Model\ConditionSetType;
use Permit\Model\UserUpdate;
use Permit\NotSet;
use Permit\Secret;
use Permit\Tests\Support\Values;
use Permit\Tests\Unit\Json\Sample;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ArgumentsTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function blankTexts(): iterable
    {
        yield 'nothing' => [''];
        yield 'a space' => [' '];
        yield 'a tab and a line break' => ["\t\r\n"];
        yield 'a no-break space' => ["\u{A0}"];
        yield 'an ideographic space' => ["\u{3000}\u{2003}"];
        yield 'a next line' => ["\u{85}"];
        yield 'five megabytes of spaces' => [str_repeat(' ', 5_000_000)];
    }

    #[Test]
    #[DataProvider('blankTexts')]
    public function findsABlankText(string $text): void
    {
        self::assertTrue(Arguments::blank($text));

        $this->expectExceptionObject(new \InvalidArgumentException('user is blank.'));

        Arguments::text('user', $text);
    }

    /** @return iterable<string, array{string}> */
    public static function otherTexts(): iterable
    {
        yield 'a word' => ['a'];
        yield 'zero' => ['0'];
        yield 'a word between spaces' => [' a '];
        yield 'an emoji' => ['😀'];
        yield 'JSON' => ['{"key":"a"}'];
        yield 'a name with braces' => ['User{a}'];
        yield 'a word behind five megabytes of spaces' => [str_repeat(' ', 5_000_000) . 'a'];
    }

    #[Test]
    #[DataProvider('otherTexts')]
    public function returnsAnyOtherTextAsItIs(string $text): void
    {
        self::assertFalse(Arguments::blank($text));
        self::assertSame($text, Arguments::text('user', $text));
    }

    #[Test]
    public function refusesATextThatIsNotUtf8(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('user is not valid UTF-8.'));

        Arguments::text('user', "\xFF");
    }

    /** @return iterable<string, array{Model}> */
    public static function models(): iterable
    {
        yield 'a model with fields' => [new Sample('a')];
        yield 'a model without a value' => [new UserUpdate()];
    }

    /** PHP makes this text of a model if the file of the caller has no strict types. */
    #[Test]
    #[DataProvider('models')]
    public function refusesTheTextFormOfAModel(Model $model): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'user is the text form of a model. Pass the key that the model has.',
        ));

        Arguments::text('user', (string) $model);
    }

    #[Test]
    public function takesATextThatIsNotUtf8ForBlank(): void
    {
        self::assertTrue(Arguments::blank("\xFF"));
    }

    #[Test]
    public function returnsAListWithAnyContent(): void
    {
        self::assertSame(['a', 1, null], Arguments::list('users', ['a', 1, null]));
    }

    #[Test]
    public function returnsAListOfTexts(): void
    {
        self::assertSame(['a', '1', ''], Arguments::texts('users', ['a', '1', '']));
        self::assertSame([], Arguments::texts('users', []));
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function otherLists(): iterable
    {
        yield 'names' => [
            ['a' => 'x'],
            'users is not a list, because its keys are not 0, 1, 2. Use array_values().',
        ];
        yield 'a gap' => [
            [0 => 'x', 2 => 'y'],
            'users is not a list, because its keys are not 0, 1, 2. Use array_values().',
        ];
        yield 'an integer' => [['a', 1], 'users[1] is a value of the type int, and not a text.'];
        yield 'null' => [[null], 'users[0] is a value of the type null, and not a text.'];
    }

    /** @param array<array-key, mixed> $list */
    #[Test]
    #[DataProvider('otherLists')]
    public function refusesAnythingButAListOfTexts(array $list, string $message): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        Arguments::texts('users', $list);
    }

    #[Test]
    public function returnsTheTextsOfAFilter(): void
    {
        self::assertSame('a', Arguments::filterText('tenant', 'a'));
        self::assertSame('userset', Arguments::filterText('type', ConditionSetType::Userset));
        self::assertSame(['a', 'b'], Arguments::filterTexts('tenants', ['a', 'b']));
    }

    #[Test]
    public function returnsNullForAFilterThatIsNotSet(): void
    {
        self::assertNull(Arguments::filterText('tenant', NotSet::Value));
        self::assertNull(Arguments::filterTexts('tenants', NotSet::Value));
    }

    #[Test]
    public function refusesABlankFilter(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'tenant is blank. Give a value, or leave it out.',
        ));

        Arguments::filterText('tenant', ' ');
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function filtersThatDoNotFilter(): iterable
    {
        yield 'an empty list' => [
            [],
            'tenants is an empty list, which names nothing to look for. Leave it out to get all.',
        ];
        yield 'a blank text' => [['a', ' '], 'tenants[1] is blank.'];
        yield 'invalid UTF-8' => [["\xFF"], 'tenants[0] is not valid UTF-8.'];
        yield 'null' => [[null], 'tenants[0] is a value of the type null, and not a text.'];
    }

    #[Test]
    public function refusesTheTextFormOfAModelInAListOfTexts(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'users[1] is the text form of a model. Pass the key that the model has.',
        ));

        Arguments::texts('users', ['a', (string) new CheckUser('ann')]);
    }

    /** @param array<array-key, mixed> $texts */
    #[Test]
    #[DataProvider('filtersThatDoNotFilter')]
    public function refusesAFilterThatWouldNotFilter(array $texts, string $message): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        Arguments::filterTexts('tenants', $texts);
    }

    #[Test]
    public function returnsAListOfModels(): void
    {
        $samples = [new Sample('a'), new Sample('b')];

        self::assertSame($samples, Arguments::models('samples', Sample::class, $samples));
        self::assertSame([], Arguments::models('samples', Sample::class, []));
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function listsWithOtherModels(): iterable
    {
        yield 'names' => [
            ['a' => new Sample('a')],
            'samples is not a list, because its keys are not 0, 1, 2. Use array_values().',
        ];
        yield 'a text' => [
            [new Sample('a'), 'b'],
            'samples[1] is a value of the type string, and not a Permit\Tests\Unit\Json\Sample.',
        ];
        yield 'another class' => [
            [new \stdClass()],
            'samples[0] is a value of the type stdClass, and not a Permit\Tests\Unit\Json\Sample.',
        ];
    }

    /** @param array<array-key, mixed> $models */
    #[Test]
    #[DataProvider('listsWithOtherModels')]
    public function refusesAnythingButAListOfTheModel(array $models, string $message): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        Arguments::models('samples', Sample::class, $models);
    }

    #[Test]
    public function returnsAWaitOfUpToAMinute(): void
    {
        foreach ([0.0, 0.5, 60.0] as $seconds) {
            self::assertSame($seconds, Arguments::wait('wait', $seconds));
        }
    }

    /** @return iterable<string, array{float}> */
    public static function otherWaits(): iterable
    {
        yield 'below zero' => [-0.1];
        yield 'above a minute' => [60.1];
        yield 'an infinity' => [INF];
        yield 'no number' => [NAN];
    }

    #[Test]
    #[DataProvider('otherWaits')]
    public function refusesAnyOtherWait(float $seconds): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'wait is not between 0 and 60 seconds.',
        ));

        Arguments::wait('wait', $seconds);
    }

    #[Test]
    public function returnsATokenAsASecret(): void
    {
        self::assertSame('!abc~', Arguments::token('elementsToken', '!abc~')->reveal());
    }

    /** PHP makes this text of a Secret if the file of the caller has no strict types. */
    #[Test]
    public function refusesTheTextFormOfASecretAsAToken(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'apiKey is the text form of a Secret. Pass what its method reveal() returns.',
        ));

        Arguments::token('apiKey', (string) new Secret(Values::SECRET));
    }

    /** @return iterable<string, array{string}> */
    public static function brokenTokens(): iterable
    {
        yield 'nothing' => [''];
        yield 'a space' => [Values::SECRET . ' x'];
        yield 'a line break at the end' => [Values::SECRET . "\n"];
        yield 'a NUL' => ["\0" . Values::SECRET];
        yield 'a delete character' => [Values::SECRET . "\x7f"];
        yield 'another alphabet' => [Values::SECRET . 'é'];
    }

    #[Test]
    #[DataProvider('brokenTokens')]
    public function refusesATokenThatAHeaderCannotHold(string $token): void
    {
        $shown = Values::trace(static fn(): mixed => Arguments::token('elementsToken', $token));

        self::assertStringContainsString(
            'InvalidArgumentException: elementsToken is empty, or has a character that a header '
                . 'cannot hold, such as a space or a line break.',
            $shown,
        );
        self::assertStringNotContainsString(Values::SECRET, $shown);
    }
}
