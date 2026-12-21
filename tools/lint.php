<?php

declare(strict_types=1);

// PHP 8.3 accepts multiple lint paths, so parse generated and handwritten files in one run.
$files = [
    dirname(__DIR__) . '/.php-cs-fixer.dist.php',
    dirname(__DIR__) . '/.github/scripts/check-coverage.php',
];
foreach (['lib', 'test', 'quickstart', 'tools'] as $directory) {
    $root = dirname(__DIR__) . '/' . $directory;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
}

$process = proc_open(
    [PHP_BINARY, '-d', 'error_reporting=-1', '-l', ...$files],
    [],
    $pipes,
);
if (!is_resource($process)) {
    throw new RuntimeException('Cannot start the PHP syntax checker.');
}
exit(proc_close($process));
