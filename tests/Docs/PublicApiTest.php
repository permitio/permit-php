<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

use Permit\Internal\Http\Request;
use Permit\Paged;
use Permit\ProxyConfigSecret;
use Permit\Secret;
use Permit\Tests\Conformance\Operations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The rules that every class of the SDK follows. */
final class PublicApiTest extends TestCase
{
    private const int MOST_REQUIRED_PARAMETERS = 5;

    /** Parameters that can hold a credential, by their name and by their type. */
    private const array SENSITIVE_NAMES = [
        'apiKey', 'body', 'elementsToken', 'headers', 'secret', 'secrets', 'token', 'values',
    ];
    private const array SENSITIVE_TYPES = [
        ProxyConfigSecret::class, Request::class, Secret::class,
    ];

    /** @return iterable<string, array{\ReflectionClass<object>}> */
    public static function classes(): iterable
    {
        foreach (PublicApi::classes() as $class) {
            yield $class->name => [$class];
        }
    }

    /** @return iterable<string, array{\ReflectionClass<object>}> */
    public static function everyClass(): iterable
    {
        foreach (PublicApi::everyClass() as $class) {
            yield $class->name => [$class];
        }
    }

    /** @return iterable<string, array{\ReflectionMethod}> The methods that send requests */
    public static function calls(): iterable
    {
        foreach (Operations::all() as $do => $operation) {
            $method = $operation->reflect();
            if ($method !== null) {
                yield $do => [$method];
            }
            $iterator = $operation->reflect(iterator: true);
            if ($iterator !== null) {
                yield "{$do}, all pages" => [$iterator];
            }
        }
    }

    /** @param \ReflectionClass<object> $class */
    #[Test]
    #[DataProvider('classes')]
    public function hasADocWithASummary(\ReflectionClass $class): void
    {
        $without = self::hasSummary($class->getDocComment()) ? [] : ['the class'];
        foreach (PublicApi::methods($class) as $method) {
            $doc = $method->getDocComment();
            // The class says what a constructor makes, so its doc can start with the parameters.
            $isFine = $method->isConstructor()
                ? $doc !== false
                : self::isOfPhp($method) || self::hasSummary($doc);
            if (!$isFine) {
                $without[] = "{$method->name}()";
            }
        }

        self::assertSame([], $without);
    }

    /** @param \ReflectionClass<object> $class */
    #[Test]
    #[DataProvider('classes')]
    public function requiresFewParameters(\ReflectionClass $class): void
    {
        $long = [];
        foreach (PublicApi::methods($class) as $method) {
            if ($method->getNumberOfRequiredParameters() > self::MOST_REQUIRED_PARAMETERS) {
                $long[] = "{$method->name}()";
            }
        }

        self::assertSame([], $long, 'More required parameters than anyone can tell apart.');
    }

    /** A loop over a Paged throws, and not the method that returns it. */
    #[Test]
    #[DataProvider('calls')]
    public function saysWhoThrowsIfACallFails(\ReflectionMethod $method): void
    {
        $doc = (string) $method->getDocComment();
        $isPaged = (string) $method->getReturnType() === Paged::class;

        self::assertSame(
            !$isPaged,
            str_contains($doc, '@throws PermitException'),
            'A call needs "@throws PermitException", and a method that returns a Paged has none.',
        );
        if ($isPaged) {
            self::assertMatchesRegularExpression(
                '/@return Paged<[^@]*\bthrows a\s[*\s]*PermitException\b/',
                $doc,
                'The text of @return has to say that a loop throws a PermitException.',
            );
        }
    }

    /** @param \ReflectionClass<object> $class */
    #[Test]
    #[DataProvider('everyClass')]
    public function hidesCredentialsInATrace(\ReflectionClass $class): void
    {
        $shown = [];
        foreach ($class->getMethods() as $method) {
            foreach ($method->getParameters() as $parameter) {
                $isHidden = $parameter->getAttributes(\SensitiveParameter::class) !== [];
                if (self::isSensitive($parameter) && !$isHidden) {
                    $shown[] = "{$method->class}::{$method->name}(\${$parameter->name})";
                }
            }
        }

        self::assertSame([], $shown, 'These parameters need #[\SensitiveParameter].');
    }

    /** @param \ReflectionClass<object> $class */
    #[Test]
    #[DataProvider('classes')]
    public function leavesTheEndOfAnObjectToPhp(\ReflectionClass $class): void
    {
        self::assertFalse($class->hasMethod('__destruct'));
    }

    #[Test]
    public function checksTypesInEveryFile(): void
    {
        $loose = array_filter(PublicApi::files(), static fn(string $file): bool => !str_contains(
            (string) file_get_contents(\dirname(__DIR__, 2) . "/src/{$file}"),
            "\ndeclare(strict_types=1);\n",
        ));

        self::assertSame([], array_values($loose));
    }

    private static function hasSummary(string|false $doc): bool
    {
        return $doc !== false && preg_match('~^/\*\*\s*(\*\s*)?[^@\s*]~', $doc) === 1;
    }

    /** Returns whether PHP says what a method does: a magic one, or one of an interface of PHP. */
    private static function isOfPhp(\ReflectionMethod $method): bool
    {
        foreach ($method->getDeclaringClass()->getInterfaces() as $interface) {
            if ($interface->isInternal() && $interface->hasMethod($method->name)) {
                return true;
            }
        }

        return str_starts_with($method->name, '__');
    }

    private static function isSensitive(\ReflectionParameter $parameter): bool
    {
        $self = $parameter->getDeclaringClass()->name ?? '';
        $types = explode('|', ltrim((string) $parameter->getType(), '?'));
        $types = str_replace('self', $self, $types);

        return \in_array($parameter->name, self::SENSITIVE_NAMES, true)
            || array_intersect($types, self::SENSITIVE_TYPES) !== [];
    }
}
