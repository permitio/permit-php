<?php

declare(strict_types=1);

namespace Permit\Tests\Support;

/** Collects what a person, a logger or an error page can see of a value. */
final class Values
{
    /** A credential that no key has. A test looks for it in everything that is shown. */
    public const string SECRET = 'permit_key_CANARY_0123456789';

    /**
     * Returns the text of each form in which PHP shows a value, by the name of the form.
     *
     * @return array<string, string>
     */
    public static function forms(mixed $value): array
    {
        $forms = [
            'var_dump' => self::printed(static function () use ($value): void {
                var_dump($value);
            }),
            'print_r' => print_r($value, true),
            'var_export' => var_export($value, true),
            'debug_zval_dump' => self::printed(static function () use ($value): void {
                debug_zval_dump($value);
            }),
            'json_encode' => (string) json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR),
            'serialize' => self::serialized($value),
            'casts' => implode("\n", self::leaves($value, [])),
        ];
        if ($value instanceof \Stringable) {
            $forms['text'] = (string) $value;
        }

        return $forms;
    }

    /**
     * Returns the text of an exception, and its trace with the arguments, as an error page prints
     * them. The trace ends at this call, because that of a test runner holds every test.
     *
     * @param \Closure(): mixed $throws A static function, so that it doesn't hold the test
     */
    public static function trace(\Closure $throws): string
    {
        try {
            $throws();
        } catch (\Throwable $e) {
            $text = (string) $e;
            foreach ($e->getTrace() as $frame) {
                if (($frame['class'] ?? null) === self::class) {
                    return $text;
                }
                $text .= print_r($frame, true);
            }
        }

        throw new \LogicException('Nothing was thrown.');
    }

    private static function printed(\Closure $print): string
    {
        ob_start();
        try {
            $print();
        } finally {
            $text = (string) ob_get_clean();
        }

        return $text;
    }

    private static function serialized(mixed $value): string
    {
        try {
            return serialize($value);
        } catch (\Exception $e) {
            return $e->getMessage();
        }
    }

    /**
     * Returns every name and value that casts to an array reach, as Monolog and dump() use them.
     *
     * @param array<int, true> $seen The objects around this value
     * @return list<string>
     */
    private static function leaves(mixed $value, array $seen): array
    {
        if (\is_object($value)) {
            $id = spl_object_id($value);
            if ($value instanceof \Closure || isset($seen[$id])) {
                return [$value::class];
            }
            $seen[$id] = true;
            $value = (array) $value;
        }
        if (!\is_array($value)) {
            return [\is_scalar($value) ? (string) $value : get_debug_type($value)];
        }
        $leaves = [];
        foreach ($value as $name => $item) {
            array_push($leaves, (string) $name, ...self::leaves($item, $seen));
        }

        return $leaves;
    }
}
