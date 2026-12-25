<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

use Permit\Tests\Docs\PublicApi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Each operation in api-specs/ir.json has a method, a unit test and wire cases. */
final class CoverageTest extends TestCase
{
    /** How many operations every Permit SDK covers. The spec kit has the same number. */
    private const int OPERATIONS = 216;

    /** The method of a service that is no operation, apart from those that are @internal. */
    private const string HELPER = 'waitForSync';

    /** @return iterable<string, array{string}> The name of each method, as the cases have it */
    public static function methods(): iterable
    {
        foreach (array_keys(Operations::all()) as $do) {
            yield $do => [$do];
        }
    }

    /** @return iterable<string, array{string}> Those that have an iterator */
    public static function lists(): iterable
    {
        foreach (Operations::all() as $do => $operation) {
            if ($operation->iterator !== null) {
                yield $do => [$do];
            }
        }
    }

    /** ConformanceTest plays every case that is not in skipped.txt. */
    #[Test]
    public function playsACaseThatSucceedsForEachOperation(): void
    {
        $operations = array_unique(Operations::ids());

        self::assertCount(self::OPERATIONS, $operations);
        self::assertSame([], array_values(array_diff($operations, Cases::operations())));
    }

    #[Test]
    public function skipsOnlyCasesThatExist(): void
    {
        $ids = array_keys(iterator_to_array(Cases::ids()));

        self::assertSame([], array_values(array_diff(array_keys(Cases::skipped()), $ids)));
    }

    #[Test]
    #[DataProvider('methods')]
    public function isCalledInAUnitTest(string $do): void
    {
        $operation = Operations::get($do);
        $files = $operation->service === 'permit'
            ? ['Unit/DecisionsTest', 'Unit/PermitTest']
            : ['Service/' . ucfirst($operation->service) . 'ServiceTest'];
        $code = '';
        foreach ($files as $file) {
            $code .= file_get_contents(\dirname(__DIR__) . "/{$file}.php");
        }

        self::assertStringContainsString("->{$operation->method}(", $code);
        if ($operation->iterator !== null) {
            self::assertStringContainsString("->{$operation->iterator}(", $code);
        }
    }

    #[Test]
    #[DataProvider('methods')]
    public function takesTheArgumentsOfTheApi(string $do): void
    {
        $operation = Operations::get($do);
        $expected = $operation->parameters();
        if ($do === 'permit.filterObjects') {
            // It has no operation: it takes objects of the caller, and how to read them.
            array_splice($expected, 3, 0, ['resourceOf']);
        }

        self::assertSame($expected, self::names($operation->reflect()));
    }

    #[Test]
    #[DataProvider('lists')]
    public function hasAnIteratorForAList(string $do): void
    {
        $operation = Operations::get($do);

        self::assertSame(
            $operation->parameters(iterator: true),
            self::names($operation->reflect(iterator: true)),
            "The iterator is {$operation->iterator}().",
        );
    }

    #[Test]
    #[DataProvider('methods')]
    public function hasEachFilterOfTheApiAndNoOther(string $do): void
    {
        $operation = Operations::get($do);
        $class = null;
        foreach ($operation->reflect()->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($parameter->name === 'filter' && $type instanceof \ReflectionNamedType) {
                $class = $type->getName();
            }
        }
        if ($class === null || !class_exists($class)) {
            self::assertSame([], $operation->filters);

            return;
        }

        self::assertEqualsCanonicalizing(
            array_map(
                static fn(string $key): string => Arguments::nameInFilter($class, $key),
                $operation->filters,
            ),
            self::names(new \ReflectionMethod($class, '__construct')),
        );
    }

    /** A method with another name than in ir.json would be left out of all other tests. */
    #[Test]
    public function hasNoPublicMethodWithoutAnOperation(): void
    {
        $known = $found = [];
        foreach (Operations::all() as $do => $operation) {
            array_push($known, $do, "{$operation->service}.{$operation->iterator}");
            if ($operation->service === 'permit') {
                continue;
            }
            $class = new \ReflectionClass(Operation::classOf($operation->service));
            foreach (PublicApi::methods($class) as $method) {
                if ($method->name !== self::HELPER) {
                    $found[] = "{$operation->service}.{$method->name}";
                }
            }
        }

        self::assertSame([], array_values(array_unique(array_diff($found, $known))));
    }

    /** @return list<string> */
    private static function names(\ReflectionMethod $method): array
    {
        return array_map(
            static fn(\ReflectionParameter $parameter): string => $parameter->name,
            $method->getParameters(),
        );
    }
}
