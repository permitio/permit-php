<?php

declare(strict_types=1);

// Fails if the tests cover too little of src/. The generated models do not count: they are many
// lines of one form, and the tests of the emitter cover each form.

const LEAST_PERCENT = 95;

// A report with fewer lines is not one of the whole SDK, so its percentage says nothing.
const LEAST_LINES = 2_600;

$arguments = array_slice($argv ?? [], 1);
if (count($arguments) !== 1) {
    fwrite(STDERR, "Usage: php tools/check-coverage.php <report of phpunit --coverage-clover>\n");
    exit(2);
}

[$path] = $arguments;
libxml_use_internal_errors(true);
$report = new DOMDocument();
if (!$report->load($path) || $report->documentElement?->tagName !== 'coverage') {
    fwrite(STDERR, "{$path} is no Clover report.\n");
    exit(1);
}

$lines = $covered = 0;
$low = [];
foreach ($report->getElementsByTagName('file') as $file) {
    $name = strstr($file->getAttribute('name'), '/src/');
    if ($name === false || str_starts_with($name, '/src/Model/')) {
        continue;
    }
    foreach ($file->childNodes as $metrics) {
        if ($metrics instanceof DOMElement && $metrics->tagName === 'metrics') {
            $of = (int) $metrics->getAttribute('statements');
            $here = (int) $metrics->getAttribute('coveredstatements');
            $lines += $of;
            $covered += $here;
            if ($here * 100 < $of * LEAST_PERCENT) {
                $left = $of - $here;
                $low[] = substr($name, 1) . ": {$left} of {$of} lines are not covered";
            }
        }
    }
}

if ($lines < LEAST_LINES) {
    fwrite(STDERR, "The report has only {$lines} lines. One of the whole SDK has at least "
        . LEAST_LINES . ".\n");
    exit(1);
}
printf("The tests cover %.2f%% of %d lines.\n", floor($covered / $lines * 10_000) / 100, $lines);
if ($covered * 100 < $lines * LEAST_PERCENT) {
    fwrite(STDERR, 'That is less than ' . LEAST_PERCENT . "%.\n" . implode("\n", $low) . "\n");
    exit(1);
}
