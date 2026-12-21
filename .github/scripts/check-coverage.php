<?php

declare(strict_types=1);

const SDK = 'lib/Permit.php';
const MINIMUM_COVERAGE = 80;

/**
 * Report changes in the public methods and return the new line numbers on this PR.
 *
 * @return array<int, true>
 */
function changedLines(): array
{
    $status = 0;
    $diff = [];
    exec('git diff --no-renames --unified=0 HEAD^1 HEAD -- lib/Permit.php', $diff, $status);
    if ($status !== 0) {
        throw new RuntimeException('Cannot read the PR merge base. Check out both parents.');
    }

    $changed = [];
    $methods = ['+' => [], '-' => []];
    foreach ($diff as $line) {
        if (preg_match('/^@@ -[\d,]+ \+(\d+)(?:,(\d+))? @@/', $line, $match)) {
            $first = (int) $match[1];
            $count = (int) ($match[2] ?? 1);
            for ($number = $first; $number < $first + $count; ++$number) {
                $changed[$number] = true;
            }
        }
        if (preg_match('/^([+-])\s*public\s+(?:static\s+)?function\s+(\w+)/', $line, $match)) {
            $methods[$match[1]][] = $match[2];
        }
    }

    $added = array_diff($methods['+'], $methods['-']);
    $removed = array_diff($methods['-'], $methods['+']);
    if ($added !== []) {
        echo 'Public methods added: ', implode(', ', $added), PHP_EOL;
    }
    if ($removed !== []) {
        echo '::warning::Public methods removed: ', implode(', ', $removed), PHP_EOL;
    }

    return $changed;
}

$path = $argv[1] ?? throw new InvalidArgumentException('Pass the PHPUnit Clover report path.');
$report = simplexml_load_file($path, SimpleXMLElement::class, LIBXML_NONET);
if ($report === false) {
    throw new RuntimeException('Cannot read PHPUnit Clover coverage.');
}
$statements = [];
foreach ($report->xpath('//file') ?: [] as $file) {
    if (realpath((string) $file['name']) !== realpath(SDK)) {
        continue;
    }
    foreach ($file->line as $line) {
        if ((string) $line['type'] === 'stmt') {
            $statements[(int) $line['num']] = (int) $line['count'] > 0;
        }
    }
}
if ($statements === [] || !is_file(SDK)) {
    throw new RuntimeException('Coverage is missing executable statements for ' . SDK);
}
if (getenv('GITHUB_EVENT_NAME') === 'pull_request') {
    $statements = array_intersect_key($statements, changedLines());
}
$total = count($statements);
$hits = count(array_filter($statements));
echo "Covered $hits of $total applicable SDK statements.", PHP_EOL;
if ($hits * 100 < $total * MINIMUM_COVERAGE) {
    throw new RuntimeException('SDK statement coverage must reach ' . MINIMUM_COVERAGE . '%.');
}
