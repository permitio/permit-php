<?php

declare(strict_types=1);

// Prints the public API of the SDK. With --write, it writes it to api/permit-php.txt.

require __DIR__ . '/../vendor/autoload.php';

use Permit\Tests\Docs\PublicApi;

$arguments = array_slice($argv ?? [], 1);
if ($arguments !== [] && $arguments !== ['--write']) {
    fwrite(STDERR, "Usage: php tools/api-snapshot.php [--write]\n");
    exit(2);
}
$snapshot = PublicApi::snapshot();
if ($arguments === []) {
    echo $snapshot;
    exit;
}
$folder = dirname(__DIR__) . '/api';
$isThere = is_dir($folder) || mkdir($folder);
if (!$isThere || file_put_contents("{$folder}/permit-php.txt", $snapshot) === false) {
    fwrite(STDERR, "The snapshot was not written to {$folder}.\n");
    exit(1);
}
