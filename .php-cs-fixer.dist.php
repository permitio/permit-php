<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

// The other lib files are generated. Keep compatibility patches separate from formatting.
$finder = Finder::create()
    ->in([__DIR__ . '/quickstart', __DIR__ . '/test', __DIR__ . '/tools'])
    ->append([
        __FILE__,
        __DIR__ . '/.github/scripts/check-coverage.php',
        __DIR__ . '/lib/Permit.php',
    ]);

return (new Config())
    ->setRules(['@PER-CS' => true])
    ->setFinder($finder);
