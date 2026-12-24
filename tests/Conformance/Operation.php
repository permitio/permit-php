<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

use Permit\Permit;

/**
 * An operation of api-specs/ir.json, and the methods of the SDK that make it.
 *
 * @phpstan-type Kind array{kind: string, name?: string, items?: array{kind: string, name?: string}}
 * @phpstan-type Argument array{name: string, in: string, key: string|null, type: Kind}
 */
final readonly class Operation
{
    /**
     * @param list<Argument> $arguments
     * @param list<string> $filters The names of the query that a filter class holds
     * @param bool $isList Whether the method returns one page of a list
     * @param bool $counts Whether the method can ask for the total count
     * @param string|null $iterator The method that returns all items of a list
     */
    public function __construct(
        public string $service,
        public string $method,
        public array $arguments,
        public array $filters,
        public bool $isList,
        public bool $counts,
        public ?string $iterator,
    ) {}

    /** Returns the method, or null if the SDK does not have it yet. */
    public function reflect(bool $iterator = false): ?\ReflectionMethod
    {
        $class = self::classOf($this->service);
        $method = $iterator ? $this->iterator : $this->method;

        return $method !== null && method_exists($class, $method)
            ? new \ReflectionMethod($class, $method)
            : null;
    }

    /** @return class-string The class with the methods of a service */
    public static function classOf(string $service): string
    {
        if ($service === 'permit') {
            return Permit::class;
        }
        $type = (new \ReflectionMethod(Permit::class, $service))->getReturnType();
        $class = $type instanceof \ReflectionNamedType ? $type->getName() : '';

        return class_exists($class)
            ? $class
            : throw new BadCase("Permit::{$service}() does not return a service.");
    }

    /** Returns the PHP form of a name of the API, such as `userId` for `user_id`. */
    public static function phpName(string $name): string
    {
        return lcfirst(str_replace('_', '', ucwords($name, '_')));
    }
}
