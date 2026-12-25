<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

/**
 * What customers can use: everything in src/ that is public and not `@internal`.
 *
 * tools/api-snapshot.php prints it, so that a change of the API shows up in a review.
 */
final class PublicApi
{
    private const string SOURCE = __DIR__ . '/../../src';

    /** The most characters of a line. A longer method has one line for each parameter. */
    private const int WIDTH = 98;

    /** @return list<string> The path of every file in src/, from there */
    public static function files(): array
    {
        $files = [];
        $folder = new \RecursiveDirectoryIterator(self::SOURCE, \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($folder) as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = substr($file->getPathname(), \strlen(self::SOURCE) + 1);
            }
        }
        sort($files);

        return $files;
    }

    /** @return list<\ReflectionClass<object>> Every class, interface and enum in src/ */
    public static function everyClass(): array
    {
        $classes = [];
        foreach (self::files() as $file) {
            $name = 'Permit\\' . strtr(substr($file, 0, -4), '/', '\\');
            if (!class_exists($name) && !interface_exists($name)) {
                throw new \LogicException("src/{$file} does not have {$name}.");
            }
            $classes[] = new \ReflectionClass($name);
        }

        return $classes;
    }

    /** @return list<\ReflectionClass<object>> Those that a customer can use */
    public static function classes(): array
    {
        return array_values(array_filter(self::everyClass(), self::isPublic(...)));
    }

    /**
     * Returns the public methods that a class has itself.
     *
     * @param \ReflectionClass<object> $class
     * @return list<\ReflectionMethod>
     */
    public static function methods(\ReflectionClass $class): array
    {
        $methods = [];
        foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $isOwn = $method->class === $class->name && $method->isUserDefined();
            if ($isOwn && !self::isInternal($method->getDocComment())) {
                $methods[] = $method;
            }
        }

        return $methods;
    }

    /** Returns the text of the snapshot. */
    public static function snapshot(): string
    {
        return implode("\n", array_map(self::describe(...), self::classes()));
    }

    /**
     * Returns the lines about one class, its members sorted by name.
     *
     * @param \ReflectionClass<object> $class
     * @throws \LogicException If a type is neither from PHP nor from the public part of the SDK
     */
    public static function describe(\ReflectionClass $class): string
    {
        $constants = $properties = [];
        foreach ($class->getReflectionConstants(\ReflectionClassConstant::IS_PUBLIC) as $constant) {
            $isOwn = $constant->class === $class->name;
            if ($isOwn && !self::isInternal($constant->getDocComment())) {
                $constants[] = self::constant($constant);
            }
        }
        foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $isOwn = $property->class === $class->name && !$class->isEnum();
            if ($isOwn && !self::isInternal($property->getDocComment())) {
                $type = self::type($property->getType(), $class);
                $properties[] = ($property->isStatic() ? 'static ' : '')
                    . ($property->isReadOnly() ? 'readonly ' : '') . "{$type} \${$property->name}";
            }
        }
        $methods = array_map(self::method(...), self::methods($class));
        $text = self::headline($class) . "\n";
        foreach ([$constants, $properties, $methods] as $members) {
            sort($members);
            foreach ($members as $member) {
                $text .= "  {$member}\n";
            }
        }

        return $text;
    }

    /** @param \ReflectionClass<object> $class */
    private static function headline(\ReflectionClass $class): string
    {
        if (is_subclass_of($class->name, \UnitEnum::class)) {
            $type = (new \ReflectionEnum($class->name))->getBackingType();

            return "enum {$class->name}" . ($type === null ? '' : ": {$type}");
        }
        $parent = $class->getParentClass();
        $interfaces = array_diff(
            $class->getInterfaceNames(),
            $parent === false ? [] : $parent->getInterfaceNames(),
        );
        sort($interfaces);
        $words = $class->isInterface()
            ? ['interface']
            : [...\Reflection::getModifierNames($class->getModifiers()), 'class'];

        return implode(' ', $words) . " {$class->name}"
            . ($parent === false ? '' : ' extends ' . self::name($parent->name, $class))
            . ($interfaces === [] ? '' : ' implements ' . implode(', ', array_map(
                static fn(string $name): string => self::name($name, $class),
                $interfaces,
            )));
    }

    private static function constant(\ReflectionClassConstant $constant): string
    {
        $value = $constant->getValue();
        if ($constant->isEnumCase()) {
            $value = $value instanceof \BackedEnum ? ' = ' . self::value($value->value) : '';

            return "case {$constant->name}{$value}";
        }
        $type = self::type($constant->getType(), $constant->getDeclaringClass());

        return "const {$type} {$constant->name} = " . self::value($value);
    }

    private static function method(\ReflectionMethod $method): string
    {
        $class = $method->getDeclaringClass();
        $parameters = [];
        foreach ($method->getParameters() as $parameter) {
            $parameters[] = self::type($parameter->getType(), $class)
                . ($parameter->isPassedByReference() ? ' &' : ' ')
                . ($parameter->isVariadic() ? '...' : '') . "\${$parameter->name}"
                . ($parameter->isDefaultValueAvailable() ? ' = ' . self::default($parameter) : '');
        }
        $return = $method->getReturnType();
        $start = ($method->isAbstract() ? 'abstract ' : '')
            . ($method->isStatic() ? 'static ' : '') . "function {$method->name}(";
        $end = $return === null ? ')' : '): ' . self::type($return, $class);
        $line = $start . implode(', ', $parameters) . $end;

        return \strlen($line) < self::WIDTH
            ? $line
            : "{$start}\n    " . implode(",\n    ", $parameters) . ",\n  {$end}";
    }

    private static function default(\ReflectionParameter $parameter): string
    {
        return $parameter->getDefaultValueConstantName()
            ?? self::value($parameter->getDefaultValue());
    }

    private static function value(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            \is_scalar($value) => var_export($value, true),
            $value instanceof \UnitEnum => $value::class . "::{$value->name}",
            \is_array($value) => '[' . implode(', ', array_map(
                static fn(string|int $key, mixed $item): string
                    => (\is_int($key) ? '' : "'{$key}' => ") . self::value($item),
                array_keys($value),
                $value,
            )) . ']',
            \is_object($value)
                && var_export($value, true) === var_export(new ($value::class)(), true)
                => 'new ' . $value::class . '()',
            default => throw new \LogicException(
                'The snapshot has no text for a ' . get_debug_type($value) . ' with arguments.',
            ),
        };
    }

    /** @param \ReflectionClass<object> $class The class that has the type */
    private static function type(?\ReflectionType $type, \ReflectionClass $class): string
    {
        $text = static fn(\ReflectionType $part): string => self::type($part, $class);
        if ($type instanceof \ReflectionUnionType) {
            return implode('|', array_map($text, $type->getTypes()));
        }
        if ($type instanceof \ReflectionIntersectionType) {
            return implode('&', array_map($text, $type->getTypes()));
        }
        if (!$type instanceof \ReflectionNamedType) {
            throw new \LogicException("{$class->name} has a member without a type.");
        }
        $name = $type->getName();
        $canBeNull = $type->allowsNull() && $name !== 'mixed' && $name !== 'null';

        return ($canBeNull ? '?' : '') . ($type->isBuiltin() ? $name : self::name($name, $class));
    }

    /**
     * Returns the name of a class that the public API can name.
     *
     * @param \ReflectionClass<object> $class The class that names it
     */
    private static function name(string $name, \ReflectionClass $class): string
    {
        if ($name === 'static') {
            return $name;
        }
        $name = $name === 'self' ? $class->name : $name;
        if (class_exists($name) || interface_exists($name)) {
            $named = new \ReflectionClass($name);
            $isOurs = str_starts_with($name, 'Permit\\') && self::isPublic($named);
            if ($isOurs || $named->isInternal()) {
                return $name;
            }
        }

        throw new \LogicException("{$class->name} is public and names {$name}, which is not.");
    }

    /** @param \ReflectionClass<object> $class */
    private static function isPublic(\ReflectionClass $class): bool
    {
        return !str_starts_with($class->name, 'Permit\Internal\\')
            && !self::isInternal($class->getDocComment());
    }

    private static function isInternal(string|false $doc): bool
    {
        return $doc !== false && str_contains($doc, '@internal');
    }
}
