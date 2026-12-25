<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

use Permit\AuthZen\AuthZenEvaluation;
use Permit\AuthZen\AuthZenResource;
use Permit\AuthZen\AuthZenSubject;
use Permit\CheckRequest;
use Permit\CheckResource;
use Permit\CheckUser;
use Permit\Internal\Json\InvalidReply;
use Permit\Tests\Generated\RequestModels;
use Permit\Tests\Support\Unsupported;

/**
 * Turns the arguments of a wire case into those of a method. An object of the SDK gets only the
 * fields that the case has.
 *
 * @phpstan-import-type Kind from Operation
 */
final class Arguments
{
    /** The names of the query that have another name in the filter classes. */
    private const array FILTERS = [
        'object' => 'objectKey',
        'proj_id' => 'projectId',
        'query' => 'queryType',
        'resource_instance_id' => 'resourceInstance',
        'role' => 'roles',
        'tenant' => 'tenants',
        'timestamp_from' => 'from',
        'timestamp_to' => 'to',
        'user' => 'users',
    ];

    /**
     * Returns the arguments by the names of the parameters. One that the case does not have is
     * missing here too, and one that the method does not have ends the test.
     *
     * @param \stdClass $args The arguments of the case, without marks. This takes them out.
     * @return array<string, mixed>
     */
    public static function of(
        \ReflectionFunctionAbstract $method,
        Operation $operation,
        \stdClass $args,
    ): array {
        $parameters = self::parameters($method);
        $arguments = [];
        foreach ($operation->arguments as $argument) {
            $place = match (true) {
                $argument['in'] === 'header' => ['token'],
                $argument['key'] === null => [$argument['in']],
                default => [$argument['in'], ...explode('.', $argument['key'])],
            };
            foreach (self::take($args, ...$place) as $value) {
                $name = Operation::phpName($argument['name']);
                $arguments[$name] = self::value($argument['type'], $value);
            }
        }
        foreach (['page', 'per_page', 'include_total_count'] as $key) {
            $name = Operation::phpName($key);
            foreach (isset($parameters[$name]) ? self::take($args, 'query', $key) : [] as $value) {
                $arguments[$name] = $value;
            }
        }
        $filter = ltrim($parameters['filter'] ?? '', '?');
        if (class_exists($filter)) {
            foreach (self::take($args, 'query') as $query) {
                $arguments['filter'] = self::filter($filter, (array) $query);
            }
        }

        return self::hasNoValue($args)
            ? $arguments
            : throw new BadCase('The method does not take ' . json_encode($args) . '.');
    }

    /**
     * Returns the parameter of a filter class for a name of the query.
     *
     * @param class-string $class
     */
    public static function nameInFilter(string $class, string $key): string
    {
        $parameters = self::parameters(new \ReflectionMethod($class, '__construct'));
        $names = str_starts_with($key, 'attr_')
            ? ['attributes']
            : [Operation::phpName($key), self::FILTERS[$key] ?? ''];
        foreach ($names as $name) {
            if (isset($parameters[$name])) {
                return $name;
            }
        }

        throw new BadCase("{$class} has no parameter for {$key}.");
    }

    /** Returns the resource of a check. The form of the value decides what the caller gives. */
    public static function resource(mixed $value): mixed
    {
        return self::object(CheckResource::class, $value);
    }

    /**
     * Takes the value at a place out of an object, and also each object that is empty then.
     *
     * @return array{}|array{mixed} Empty if there is no such place
     */
    private static function take(\stdClass $from, string $name, string ...$rest): array
    {
        if (!property_exists($from, $name)) {
            return [];
        }
        $value = ((array) $from)[$name];
        $found = [$value];
        if ($rest !== [] && $value instanceof \stdClass) {
            $found = self::take($value, ...$rest);
            if ((array) $value !== []) {
                return $found;
            }
        }
        unset($from->{$name});

        return $found;
    }

    /** Returns whether a value is an object with nothing but such objects in it. */
    private static function hasNoValue(mixed $value): bool
    {
        if (!$value instanceof \stdClass) {
            return false;
        }
        foreach ((array) $value as $item) {
            if (!self::hasNoValue($item)) {
                return false;
            }
        }

        return true;
    }

    /** @param Kind $type */
    private static function value(array $type, mixed $value): mixed
    {
        $items = $type['items'] ?? null;

        return match (true) {
            $type['kind'] === 'model' => self::model($type['name'] ?? '', $value),
            $type['kind'] === 'map' => self::map($value),
            $items !== null && \is_array($value) => array_map(
                static fn(mixed $item): mixed => self::value($items, $item),
                $value,
            ),
            default => $value,
        };
    }

    private static function model(string $name, mixed $value): mixed
    {
        return match ($name) {
            'User' => self::object(CheckUser::class, $value),
            'Resource' => self::resource($value),
            'CheckRequest' => self::object(CheckRequest::class, $value, [
                'user' => static fn(mixed $user): mixed => self::object(CheckUser::class, $user),
                'resource' => self::resource(...),
            ]),
            'AuthZenSubject' => self::subject($value),
            'AuthZenResource' => self::authZenResource($value),
            'AuthZenEvaluation' => self::object(AuthZenEvaluation::class, $value, [
                'subject' => self::subject(...),
                'action' => static fn(mixed $action): mixed
                    => $action instanceof \stdClass ? $action->name ?? null : $action,
                'resource' => self::authZenResource(...),
            ]),
            default => self::requestModel($name, $value),
        };
    }

    /** Returns a model of the API. The reader refuses what the types of the model do not take. */
    private static function requestModel(string $name, mixed $value): mixed
    {
        try {
            return RequestModels::read($name, $value, 'body');
        } catch (InvalidReply $e) {
            throw new Unsupported('typed', previous: $e);
        }
    }

    private static function subject(mixed $value): mixed
    {
        return self::object(AuthZenSubject::class, $value);
    }

    /** AuthZEN has no field for the tenant, so a case has it in the properties. */
    private static function authZenResource(mixed $value): mixed
    {
        if ($value instanceof \stdClass && ($value->properties ?? null) instanceof \stdClass) {
            foreach (self::take($value->properties, 'tenant') as $tenant) {
                $value->tenant = $tenant;
            }
        }

        return self::object(AuthZenResource::class, $value);
    }

    /**
     * Returns an object of the SDK for one of the case, and any other value as it is.
     *
     * @param class-string $class
     * @param array<string, \Closure(mixed): mixed> $readers For the fields that are no plain values
     */
    private static function object(string $class, mixed $value, array $readers = []): mixed
    {
        if (!$value instanceof \stdClass) {
            return $value;
        }
        $parameters = self::parameters(new \ReflectionMethod($class, '__construct'));
        $arguments = [];
        foreach ((array) $value as $field => $item) {
            $name = Operation::phpName((string) $field);
            if (!isset($parameters[$name])) {
                throw new BadCase("{$class} has no {$name}.");
            }
            $arguments[$name] = isset($readers[$name]) ? $readers[$name]($item) : self::map($item);
        }

        return new $class(...$arguments);
    }

    /**
     * @param class-string $class
     * @param array<array-key, mixed> $query
     */
    private static function filter(string $class, array $query): object
    {
        $parameters = self::parameters(new \ReflectionMethod($class, '__construct'));
        $arguments = $attributes = [];
        foreach ($query as $key => $value) {
            $key = (string) $key;
            if (str_starts_with($key, 'attr_')) {
                $attributes[substr($key, 5)] = $value;
                continue;
            }
            $name = self::nameInFilter($class, $key);
            $isTime = str_contains($parameters[$name], \DateTimeInterface::class);
            $arguments[$name] = $isTime && \is_string($value)
                ? new \DateTimeImmutable($value)
                : $value;
        }
        if ($attributes !== []) {
            $arguments['attributes'] = $attributes;
        }

        return new $class(...$arguments);
    }

    /** Returns the values of an object by name, as PHP code gives them, and other values as is. */
    private static function map(mixed $value): mixed
    {
        return $value instanceof \stdClass ? (array) $value : $value;
    }

    /** @return array<string, string> The types of the parameters, by name */
    private static function parameters(\ReflectionFunctionAbstract $function): array
    {
        $types = [];
        foreach ($function->getParameters() as $parameter) {
            $types[$parameter->getName()] = (string) $parameter->getType();
        }

        return $types;
    }
}
