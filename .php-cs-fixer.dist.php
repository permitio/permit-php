<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$finder = Finder::create()
    ->in(__DIR__)
    ->exclude(['api-specs', 'node_modules', 'vendor'])
    ->append([__FILE__]);

return (new Config())
    ->setRules(['@PER-CS' => true])
    ->setFinder($finder);
