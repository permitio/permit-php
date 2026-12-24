<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

/**
 * The wire cases of api-specs/conformance.
 *
 * @phpstan-type File array{
 *     format: int,
 *     secrets: array<string, string>,
 *     cases: list<array{id: string, do: string}>,
 * }
 */
final class Cases
{
    private const string FILES = __DIR__ . '/../../api-specs/conformance/*.json';

    /** A case is deeper than the 512 levels that json_decode() reads by default. */
    public const int LEVELS = 4096;

    /** @var array<string, string>|null */
    private static ?array $secrets = null;

    /**
     * Returns the ID of each case whose method the SDK has. CoverageTest counts the methods that
     * are missing.
     *
     * @return iterable<string, array{string}>
     */
    public static function ids(): iterable
    {
        foreach (self::files() as $file) {
            foreach ($file['cases'] as $case) {
                $operation = Operations::get($case['do']);
                if ($operation->reflect(iterator: \array_key_exists('take', $case)) !== null) {
                    yield $case['id'] => [$case['id']];
                }
            }
        }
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
