<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Model;
use Permit\Secret;
use Permit\Tests\Support\Values;
use Permit\Tests\Unit\Json\Sample;
use Permit\Tests\Unit\Json\SampleKind;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ModelTest extends TestCase
{
    private const string EMAIL = 'alice@example.com';

    #[Test]
    public function isEqualToAModelWithTheSameValues(): void
    {
        $sample = new Sample('a', attributes: ['x' => 1, 'y' => [2]], kind: SampleKind::First);

        self::assertTrue($sample->equals(
            new Sample('a', attributes: ['y' => [2], 'x' => 1], kind: 'first'),
        ));
        self::assertFalse($sample->equals(
            new Sample('a', attributes: ['y' => ['2'], 'x' => 1], kind: 'first'),
        ));
        self::assertFalse((new Sample('1e3'))->equals(new Sample('1000')));
    }

    #[Test]
    public function isNotEqualToAModelOfAnotherClass(): void
    {
        $other = new readonly class extends Model {
            public function wire(): array
            {
                return (new Sample('a'))->wire();
            }
        };

        self::assertFalse((new Sample('a'))->equals($other));
        self::assertFalse($other->equals(new Sample('a')));
    }

    #[Test]
    public function comparesTheValuesOfSecrets(): void
    {
        $sample = new Sample('a', secret: new Secret('1e3'));

        self::assertTrue($sample->equals(new Sample('a', secret: new Secret('1e3'))));
        self::assertFalse($sample->equals(new Sample('a', secret: new Secret('1000'))));
    }

    #[Test]
    public function writesItsFieldsAsJson(): void
    {
        $sample = new Sample(
            'a',
            email: self::EMAIL,
            attributes: [],
            secret: new Secret(Values::SECRET),
            parts: [new Sample('b', email: null)],
        );

        self::assertSame(
            '{"attributes":{},"email":"alice@example.com","key":"a",'
                . '"parts":[{"email":null,"key":"b"}],"secret":"[REDACTED]"}',
            json_encode($sample),
        );
    }

    #[Test]
    public function hidesPersonalDataInItsTextAndInADump(): void
    {
        $sample = self::personal();

        self::assertSame(
            'Sample{"key":"a","email":"[REDACTED]","attributes":"[REDACTED]","kind":null,'
                . '"secret":null,"createdAt":"2026-01-02T03:04:05.000000+00:00",'
                . '"parts":[{"key":"b","email":"[REDACTED]","kind":null,"secret":null,'
                . '"createdAt":null,"parts":null}]}',
            (string) $sample,
        );
        $forms = Values::forms($sample);
        foreach (['text', 'var_dump', 'print_r', 'debug_zval_dump'] as $form) {
            self::assertStringContainsString('[REDACTED]', $forms[$form], $form);
            self::assertStringNotContainsString(self::EMAIL, $forms[$form], $form);
            self::assertStringNotContainsString('finance', $forms[$form], $form);
        }
    }

    #[Test]
    public function showsPersonalDataInTheFormsThatHoldTheWholeValue(): void
    {
        $forms = Values::forms(self::personal());

        foreach (['json_encode', 'var_export', 'casts', 'serialize'] as $form) {
            self::assertStringContainsString(self::EMAIL, $forms[$form], $form);
        }
    }

    #[Test]
    public function showsASecretInNoForm(): void
    {
        $sample = new Sample('a', parts: [new Sample('b', secret: new Secret(Values::SECRET))]);

        foreach (Values::forms($sample) as $form => $text) {
            self::assertNotSame('', $text, $form);
            self::assertStringNotContainsString(Values::SECRET, $text, $form);
        }
    }

    #[Test]
    public function writesATextOnOneLine(): void
    {
        $lines = (string) new Sample("a\nb\x1b\u{2028}");
        $invalid = (string) new Sample("\xFF");

        self::assertStringStartsWith('Sample{"key":"a\nb\u001b\u2028",', $lines);
        self::assertStringStartsWith('Sample{"key":"\ufffd",', $invalid);
    }

    private static function personal(): Sample
    {
        return new Sample(
            'a',
            email: self::EMAIL,
            attributes: ['department' => 'finance'],
            createdAt: new \DateTimeImmutable('2026-01-02T03:04:05Z'),
            parts: [new Sample('b', email: self::EMAIL)],
        );
    }
}
