<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Scope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ScopeTest extends TestCase
{
    #[Test]
    public function holdsTheProjectAndTheEnvironment(): void
    {
        $scope = new Scope('p', 'e');

        self::assertSame(['p', 'e'], [$scope->project, $scope->environment]);
        self::assertNull((new Scope('p'))->environment);
        self::assertNull((new Scope(null))->project);
    }

    /** @return iterable<string, array{string}> */
    public static function refused(): iterable
    {
        yield 'nothing' => [''];
        yield 'a space' => [' '];
        yield 'a dot' => ['.'];
        yield 'two dots' => ['..'];
        yield 'a slash' => ['a/b'];
        yield 'a backslash' => ['a\b'];
        yield 'a question mark' => ['a?b'];
        yield 'a number sign' => ['a#b'];
        yield 'an escaped slash' => ['a%2Fb'];
        yield 'a semicolon at the end' => ['a;'];
        yield 'a line break' => ["a\n"];
        yield 'invalid UTF-8' => ["a\xFF"];
    }

    #[Test]
    #[DataProvider('refused')]
    public function refusesAKeyWithAnotherMeaningInAPath(string $key): void
    {
        foreach (['project' => [$key, 'e'], 'environment' => ['p', $key]] as $name => $parts) {
            try {
                new Scope(...$parts);
                self::fail("The {$name} was not refused.");
            } catch (\InvalidArgumentException $e) {
                self::assertStringStartsWith("{$name} ", $e->getMessage());
            }
        }
    }
}
