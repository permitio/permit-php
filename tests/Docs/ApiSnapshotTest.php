<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

use Permit\ClientOptions;
use Permit\Exception\ApiException;
use Permit\Internal\Http\Route;
use Permit\Model\UserUpdate;
use Permit\Paged;
use Permit\Scope;
use Permit\SyncPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The snapshot of the public API shows every change that a customer can notice. */
final class ApiSnapshotTest extends TestCase
{
    /** @return iterable<string, array{class-string, string}> */
    public static function classes(): iterable
    {
        yield 'an enum has its cases' => [SyncPolicy::class, <<<'TEXT'
            enum Permit\SyncPolicy: string
              case Fail = 'fail'
              case Ignore = 'ignore'

            TEXT];
        yield 'a class has its constructor and properties' => [Scope::class, <<<'TEXT'
            final readonly class Permit\Scope
              readonly ?string $environment
              readonly ?string $project
              function __construct(?string $project, ?string $environment = null)

            TEXT];
        yield 'an update can say null and not set' => [UserUpdate::class, <<<'TEXT'
            final readonly class Permit\Model\UserUpdate extends Permit\Model
              readonly Permit\NotSet|array|null $attributes
              readonly Permit\NotSet|string|null $email
              readonly Permit\NotSet|string|null $firstName
              readonly Permit\NotSet|string|null $lastName
              function __construct(
                Permit\NotSet|array|null $attributes = Permit\NotSet::Value,
                Permit\NotSet|string|null $email = Permit\NotSet::Value,
                Permit\NotSet|string|null $firstName = Permit\NotSet::Value,
                Permit\NotSet|string|null $lastName = Permit\NotSet::Value,
              )

            TEXT];
        yield 'a constructor that is internal is left out' => [Paged::class, <<<'TEXT'
            final readonly class Permit\Paged implements IteratorAggregate, Traversable
              function getIterator(): Generator

            TEXT];
    }

    /** @param class-string $class */
    #[Test]
    #[DataProvider('classes')]
    public function describesWhatIsPublic(string $class, string $text): void
    {
        self::assertSame($text, PublicApi::describe(new \ReflectionClass($class)));
    }

    #[Test]
    public function writesADefaultAsCode(): void
    {
        $text = PublicApi::describe(new \ReflectionClass(ClientOptions::class));

        self::assertStringContainsString('float $timeout = 30.0,', $text);
        self::assertStringContainsString(
            'Permit\RetryPolicy $retry = new Permit\RetryPolicy(),',
            $text,
        );
        self::assertStringContainsString("?string \$defaultTenant = 'default',", $text);
        self::assertStringContainsString('array $context = [],', $text);
    }

    /** A line that changed or that is gone can break the code of a customer. */
    #[Test]
    public function isCurrent(): void
    {
        self::assertStringEqualsFile(
            \dirname(__DIR__, 2) . '/api/permit-php.txt',
            PublicApi::snapshot(),
            'The public API changed. If that is intended, run composer api, and review the change.',
        );
    }

    #[Test]
    public function hasEveryPublicClassAndNoOther(): void
    {
        $snapshot = PublicApi::snapshot();

        self::assertStringContainsString("\nclass Permit\\Exception\\ApiException", $snapshot);
        self::assertStringNotContainsString('Permit\Internal', $snapshot);
        self::assertStringNotContainsString('function wire(', $snapshot);
    }

    #[Test]
    public function refusesATypeOfAnotherPackage(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('names PHPUnit\Framework\Assert, which is not.');

        PublicApi::describe(new \ReflectionClass(TestCase::class));
    }

    #[Test]
    public function refusesATypeThatIsInternal(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Permit\Internal\Http\Resend');

        PublicApi::describe(new \ReflectionClass(Route::class));
    }
}
