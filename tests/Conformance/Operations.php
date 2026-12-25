<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

/**
 * The operations of api-specs/ir.json.
 *
 * @phpstan-import-type Argument from Operation
 * @phpstan-type Row array{
 *     service: string,
 *     method: string,
 *     arguments: list<Argument>,
 *     query: list<array{name: string, source: string}>,
 *     paging: array{iterator: array{name: string}|null}|null,
 * }
 */
final class Operations
{
    private const string FILE = __DIR__ . '/../../api-specs/ir.json';

    /**
     * Two methods that are no operation in ir.json, and one that takes the fields of its only
     * argument there.
     */
    private const string OWN = <<<'JSON'
        {"operations": [
          {"service": "permit", "method": "getUserPermissions", "query": [], "paging": null,
           "arguments": [
            {"name": "user", "in": "body", "key": "user",
             "type": {"kind": "model", "name": "User"}},
            {"name": "tenants", "in": "body", "key": "tenants", "type": {"kind": "any"}},
            {"name": "resources", "in": "body", "key": "resources", "type": {"kind": "any"}},
            {"name": "resource_types", "in": "body", "key": "resource_types",
             "type": {"kind": "any"}},
            {"name": "context", "in": "body", "key": "context", "type": {"kind": "map"}}]},
          {"service": "permit", "method": "filterObjects", "query": [], "paging": null,
           "arguments": [
            {"name": "user", "in": "body", "key": "user",
             "type": {"kind": "model", "name": "User"}},
            {"name": "action", "in": "body", "key": "action", "type": {"kind": "string"}},
            {"name": "objects", "in": "body", "key": "objects", "type": {"kind": "any"}},
            {"name": "context", "in": "body", "key": "context", "type": {"kind": "map"}}]},
          {"service": "users", "method": "getAssignedRoles", "query": [],
           "paging": {"iterator": {"name": "getAssignedRoles"}},
           "arguments": [
            {"name": "user", "in": "query", "key": "user", "type": {"kind": "string"}},
            {"name": "tenant", "in": "query", "key": "tenant", "type": {"kind": "string"}}]}
        ]}
        JSON;

    /** @var array<string, Operation>|null */
    private static ?array $all = null;

    /** Returns the operation that `do` of a case names. */
    public static function get(string $do): Operation
    {
        return self::all()[$do] ?? throw new BadCase("There is no operation {$do}.");
    }

    /** @return array<string, Operation> By the name that `do` of a case has */
    public static function all(): array
    {
        return self::$all ??= self::read(self::OWN) + self::read(self::ofTheKit());
    }

    /**
     * Returns the ID of each operation, and of each route of the PDP container that serves one of
     * them when facts go through the PDP. The spec kit counts these.
     *
     * @return list<string>
     */
    public static function ids(): array
    {
        /** @var array<'operations'|'container_routes', list<array{id: string}>> $found */
        $found = json_decode(self::ofTheKit(), true, 512, JSON_THROW_ON_ERROR);

        return array_column([...$found['operations'], ...$found['container_routes']], 'id');
    }

    private static function ofTheKit(): string
    {
        $text = file_get_contents(self::FILE);

        return $text === false ? throw new \RuntimeException('There is no ir.json.') : $text;
    }

    /** @return array<string, Operation> */
    private static function read(string $json): array
    {
        /** @var array{operations: list<Row>} $found */
        $found = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $operations = [];
        foreach ($found['operations'] as $row) {
            $filters = [];
            foreach ($row['query'] as $parameter) {
                if ($parameter['source'] === 'filter') {
                    $filters[] = $parameter['name'];
                }
            }
            $operations["{$row['service']}.{$row['method']}"] = new Operation(
                $row['service'],
                $row['method'],
                $row['arguments'],
                array_values(array_diff($filters, ['include_total_count'])),
                hasPages: \in_array('page', array_column($row['query'], 'name'), true),
                hasTotal: \in_array('include_total_count', $filters, true),
                iterator: $row['paging']['iterator']['name'] ?? null,
            );
        }

        return $operations;
    }
}
