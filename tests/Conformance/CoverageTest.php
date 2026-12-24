<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

use Permit\Tests\Docs\PublicApi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Compares the methods of the services with the operations in api-specs/ir.json. */
final class CoverageTest extends TestCase
{
    /** The method of a service that is no operation, apart from those that are @internal. */
    private const string HELPER = 'waitForSync';

    /** @return iterable<string, array{string}> The operations that the SDK has */
    public static function operations(): iterable
    {
        foreach (Operations::all() as $do => $operation) {
            if ($operation->reflect() !== null) {
                yield $do => [$do];
            }
        }
    }

    /** @return iterable<string, array{string}> Those of them that have an iterator */
    public static function lists(): iterable
    {
        foreach (self::operations() as $do => $row) {
            if (Operations::get($do)->iterator !== null) {
                yield $do => $row;
            }
        }
    }

    #[Test]
    #[DataProvider('operations')]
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
    #[DataProvider('operations')]
    public function hasEachFilterOfTheApiAndNoOther(string $do): void
    {
        $operation = Operations::get($do);
        $class = null;
        foreach ($operation->reflect()?->getParameters() ?? [] as $parameter) {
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
        $missing = 0;
        foreach (Operations::all() as $do => $operation) {
            array_push($known, $do, "{$operation->service}.{$operation->iterator}");
            $missing += $operation->reflect() === null ? 1 : 0;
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
        fprintf(STDERR, "\nOperations without a method: %d\n", $missing);

        self::assertSame([], array_values(array_unique(array_diff($found, $known))));
    }

    /** @return list<string> */
    private static function names(?\ReflectionMethod $method): array
    {
        return array_map(
            static fn(\ReflectionParameter $parameter): string => $parameter->name,
            $method?->getParameters() ?? [],
        );
    }
}
