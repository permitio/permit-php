<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

use Permit\Tests\Support\StubServer;

/**
 * Makes a reply of the Permit API or the PDP from api-specs/ir.json.
 *
 * @phpstan-import-type Step from StubServer
 * @phpstan-type Type array{kind: string, name?: string, items?: mixed, values?: mixed}
 * @phpstan-type Field array{name: string, type: Type, required: bool, nullable: bool}
 * @phpstan-type Row array{
 *     http_method: string,
 *     path: string,
 *     container_path: string|null,
 *     reply: array{type: Type|null, shapes: list<string>, statuses: list<int>},
 * }
 */
final class SampleReply
{
    private const string FILE = __DIR__ . '/../../api-specs/ir.json';

    /**
     * @var array{
     *     operations: list<Row>,
     *     models: array<string, array{fields?: list<Field>, values?: list<string>}>,
     * }|null
     */
    private static ?array $kit = null;

    /**
     * @param string $request The method and the target
     * @param array<array-key, mixed> $values
     * @param int|null $status Null for the usual one of the operation
     * @return Step
     */
    public static function to(string $request, array $values, ?int $status = null): array
    {
        $reply = self::operation($request)['reply'];
        $status ??= $reply['statuses'][0];
        if ($reply['type'] === null) {
            return $values === []
                ? StubServer::reply($status, $status === 204 ? '' : '{}')
                : throw new \LogicException("{$request} has no value in its reply.");
        }
        $value = self::value($reply['type'], $values, $request);
        if (\in_array('page', $reply['shapes'], true)) {
            $count = \count($values);
            $value = ['data' => $value, 'total_count' => $count, 'page_count' => min(1, $count)];
        }

        return StubServer::reply($status, json_encode($value, JSON_THROW_ON_ERROR));
    }

    /** @return Row */
    private static function operation(string $request): array
    {
        [$method, $target] = explode(' ', $request, 2);
        $path = explode('/', explode('?', $target)[0]);
        $found = null;
        $fewest = \PHP_INT_MAX;
        foreach (self::kit()['operations'] as $row) {
            foreach ([$row['path'], $row['container_path']] as $template) {
                $keys = $template === null || $row['http_method'] !== $method
                    ? null
                    : self::keys(explode('/', $template), $path);
                // "/bulk" is a path of its own, and fits a path with a key there as well.
                if ($keys !== null && $keys < $fewest) {
                    [$found, $fewest] = [$row, $keys];
                }
            }
        }

        return $found ?? throw new \LogicException("The spec kit has no operation for {$request}.");
    }

    /**
     * Returns how many parts of the template are placeholders, or null if the path does not fit.
     *
     * @param list<string> $template
     * @param list<string> $path
     */
    private static function keys(array $template, array $path): ?int
    {
        if (\count($template) !== \count($path)) {
            return null;
        }
        $keys = 0;
        foreach ($template as $index => $part) {
            if (str_starts_with($part, '{')) {
                ++$keys;
            } elseif ($part !== $path[$index]) {
                return null;
            }
        }

        return $keys;
    }

    /** @param Type $type */
    private static function value(array $type, mixed $given, string $place): mixed
    {
        /** @var Type $inner */
        $inner = $type['items'] ?? $type['values'] ?? ['kind' => 'any'];

        return match (true) {
            !\is_array($given) || !\in_array($type['kind'], ['model', 'list', 'page', 'map'], true)
                => $given,
            $type['kind'] === 'model' => self::model($type['name'] ?? '', $given, $place),
            $type['kind'] === 'map' => (object) array_map(
                static fn(mixed $value): mixed => self::value($inner, $value, $place),
                $given,
            ),
            default => array_map(
                static fn(mixed $item): mixed => self::value($inner, $item, $place),
                array_values($given),
            ),
        };
    }

    /**
     * Adds what is required to the values that are given.
     *
     * @param array<array-key, mixed> $given
     */
    private static function model(string $name, array $given, string $place): \stdClass
    {
        $model = [];
        foreach (self::kit()['models'][$name]['fields'] ?? [] as $field) {
            $key = $field['name'];
            if (\array_key_exists($key, $given)) {
                $model[$key] = self::value($field['type'], $given[$key], "{$place} {$key}");
            } elseif ($field['required']) {
                $model[$key] = $field['nullable']
                    ? null
                    : self::anything($field['type'], $key, $place);
            }
        }
        $unknown = array_diff_key($given, $model);

        return $unknown === []
            ? (object) $model
            : throw new \LogicException(
                "{$name} has no field " . implode(', ', array_keys($unknown)) . ": {$place}",
            );
    }

    /** @param Type $type */
    private static function anything(array $type, string $key, string $place): mixed
    {
        return match ($type['kind']) {
            'uuid' => '11111111111141118111111111111111',
            'date-time' => '2026-01-02T03:04:05Z',
            'integer' => 1,
            'boolean' => false,
            'list' => [],
            'map' => new \stdClass(),
            'enum' => self::kit()['models'][$type['name'] ?? '']['values'][0] ?? $key,
            'model' => self::model($type['name'] ?? '', [], "{$place} {$key}"),
            default => $key,
        };
    }

    /**
     * @return array{
     *     operations: list<Row>,
     *     models: array<string, array{fields?: list<Field>, values?: list<string>}>,
     * }
     */
    private static function kit(): array
    {
        if (self::$kit === null) {
            /**
             * @var array{
             *     operations: list<Row>,
             *     models: list<array{name: string, fields?: list<Field>, values?: list<string>}>,
             * } $kit
             */
            $kit = json_decode(
                (string) file_get_contents(self::FILE),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            self::$kit = [
                'operations' => $kit['operations'],
                'models' => array_column($kit['models'], null, 'name'),
            ];
        }

        return self::$kit;
    }
}
