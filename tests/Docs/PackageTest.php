<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What an application gets with this package. tools/rehearse.sh builds and installs it. */
final class PackageTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    #[Test]
    public function needsNoOtherPackage(): void
    {
        $manifest = json_decode(self::read('composer.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);

        self::assertSame(
            ['php' => '^8.3', 'php-64bit' => '*', 'ext-curl' => '*', 'ext-json' => '*'],
            $manifest['require'] ?? null,
        );
    }

    /** A new file of the repository stays out of the package until somebody lists it. */
    #[Test]
    public function holdsTheCodeAndTheListedFiles(): void
    {
        $files = [];
        foreach (explode("\n", trim(self::git(['ls-files']))) as $file) {
            $files[explode('/', $file)[0]][] = $file;
        }
        $code = $files['src'] ?? [];
        $others = [];
        $attributes = self::git(['check-attr', 'export-ignore', '--', ...array_keys($files)]);
        foreach (explode("\n", trim($attributes)) as $line) {
            [$top, , $value] = explode(': ', $line);
            if ($value !== 'set' && $top !== 'src') {
                array_push($others, ...$files[$top] ?? []);
            }
        }

        self::assertSame(self::read('tools/package-files.txt'), implode("\n", $others) . "\n");
        self::assertNotSame([], $code);
        self::assertSame([], preg_grep('/\.php$/', $code, PREG_GREP_INVERT));
    }

    private static function read(string $file): string
    {
        return (string) file_get_contents(self::ROOT . '/' . $file);
    }

    /** @param list<string> $arguments */
    private static function git(array $arguments): string
    {
        $process = proc_open(['git', ...$arguments], [1 => ['pipe', 'w']], $pipes, self::ROOT);
        self::assertNotFalse($process);
        $output = (string) stream_get_contents($pipes[1]);
        self::assertSame(0, proc_close($process));

        return $output;
    }
}
