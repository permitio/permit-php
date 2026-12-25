<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

/**
 * The wire cases of api-specs/conformance.
 *
 * @phpstan-type File array{
 *     format: int,
 *     secrets: array<string, string>,
 *     cases: list<array{id: string, operation: string, ok?: mixed}>,
 * }
 */
final class Cases
{
    private const string FILES = __DIR__ . '/../../api-specs/conformance/*.json';

    /** Has a line with the ID and the reason of each case that PHP cannot play. */
    private const string SKIPPED = __DIR__ . '/skipped.txt';

    /** A case is deeper than the 512 levels that json_decode() reads by default. */
    public const int LEVELS = 4096;

    /** @var array<string, string>|null */
    private static ?array $secrets = null;

    /** @var array<string, string>|null */
    private static ?array $skipped = null;

    /** @return iterable<string, array{string}> The ID of each case */
    public static function ids(): iterable
    {
        foreach (self::files() as $file) {
            foreach ($file['cases'] as $case) {
                yield $case['id'] => [$case['id']];
            }
        }
    }

    /** @return list<string> The ID of each operation with a case that is played and succeeds */
    public static function operations(): array
    {
        $operations = [];
        foreach (self::files() as $file) {
            foreach ($file['cases'] as $case) {
                $succeeds = \array_key_exists('ok', $case);
                if ($succeeds && !\array_key_exists($case['id'], self::skipped())) {
                    $operations[$case['operation']] = true;
                }
            }
        }

        return array_keys($operations);
    }

    /** @return array<string, string> The reason for each case that PHP cannot play, by its ID */
    public static function skipped(): array
    {
        if (self::$skipped === null) {
            $lines = file(self::SKIPPED, FILE_IGNORE_NEW_LINES);
            if ($lines === false) {
                throw new \RuntimeException('tests/Conformance/skipped.txt cannot be read.');
            }
            self::$skipped = [];
            foreach ($lines as $line) {
                [$id, $reason] = explode(' ', $line) + [1 => ''];
                self::$skipped[$id] = $reason;
            }
        }

        return self::$skipped;
    }

    /** @return array<string, string> The made-up texts that the mark `$secret` names */
    public static function secrets(): array
    {
        return self::$secrets ??= array_merge(
            ...array_map(static fn(array $file): array => $file['secrets'], [...self::files()]),
        );
    }

    /** @return \Generator<int, File> */
    private static function files(): \Generator
    {
        foreach ((array) glob(self::FILES) as $path) {
            /** @var File $file */
            $file = json_decode(
                (string) file_get_contents((string) $path),
                true,
                self::LEVELS,
                JSON_THROW_ON_ERROR,
            );

            yield $file['format'] === 1
                ? $file
                : throw new BadCase("{$path} has the format {$file['format']}, and not 1.");
        }
    }
}
