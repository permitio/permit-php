<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Secret;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SecretTest extends TestCase
{
    #[Test]
    public function revealsItsValue(): void
    {
        $secret = new Secret(Values::SECRET);

        self::assertSame(Values::SECRET, $secret->reveal());
        self::assertSame(Values::SECRET, (clone $secret)->reveal());
    }

    #[Test]
    public function comparesTexts(): void
    {
        self::assertTrue((new Secret('a'))->equals(new Secret('a')));
        self::assertFalse((new Secret('a'))->equals(new Secret('b')));
        self::assertFalse((new Secret('1e3'))->equals(new Secret('1000')));
    }

    #[Test]
    public function showsItsValueInNoForm(): void
    {
        $secret = new Secret(Values::SECRET);
        $holder = new class ($secret) {
            /** @var list<Secret> */
            public array $list;

            public function __construct(public readonly Secret $secret)
            {
                $this->list = [$secret];
            }
        };

        foreach ([$secret, [$secret], $holder] as $value) {
            foreach (Values::forms($value) as $form => $text) {
                self::assertNotSame('', $text, $form);
                self::assertStringNotContainsString(Values::SECRET, $text, $form);
            }
        }
        self::assertSame('[REDACTED]', (string) $secret);
        self::assertSame('"[REDACTED]"', json_encode($secret));
        self::assertStringContainsString('[REDACTED]', print_r($secret, true));
    }

    #[Test]
    public function showsItsValueInNoTrace(): void
    {
        $shown = Values::trace(static function (): never {
            $fails = static fn(Secret $secret): never => throw new \RuntimeException('Failed');
            $fails(new Secret(Values::SECRET));
        });

        self::assertStringContainsString('Permit\Secret', $shown);
        self::assertStringNotContainsString(Values::SECRET, $shown);
    }

    #[Test]
    public function cannotBeSerialized(): void
    {
        $this->expectExceptionObject(new \LogicException(
            'A Secret cannot be serialized. Store the text itself.',
        ));

        serialize(new Secret(Values::SECRET));
    }

    #[Test]
    public function cannotBeUnserialized(): void
    {
        $this->expectExceptionObject(new \LogicException('A Secret cannot be unserialized.'));

        unserialize('O:13:"Permit\Secret":0:{}');
    }
}
