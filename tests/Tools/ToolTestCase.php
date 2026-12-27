<?php

declare(strict_types=1);

namespace Permit\Tests\Tools;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/** Runs a program of tools/ on the files of a temporary folder. */
abstract class ToolTestCase extends TestCase
{
    protected string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/permit-php-' . bin2hex(random_bytes(8));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        $inside = new RecursiveDirectoryIterator($this->folder, FilesystemIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($inside, RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            if ($file instanceof SplFileInfo) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
        }
        rmdir($this->folder);
    }

    /** @param array<string, string> $files The content of each file, by its path */
    protected function write(array $files): void
    {
        foreach ($files as $path => $content) {
            $file = "{$this->folder}/{$path}";
            if (!is_dir(\dirname($file))) {
                mkdir(\dirname($file), recursive: true);
            }
            file_put_contents($file, $content);
        }
    }

    protected function read(string $path): string
    {
        return (string) file_get_contents("{$this->folder}/{$path}");
    }

    /** @return array{int, string} The exit code and what the program printed */
    protected function runTool(string $name, string ...$arguments): array
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . "/../../tools/{$name}", ...array_values($arguments)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertNotFalse($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

        return [proc_close($process), $output];
    }
}
