<?php

declare(strict_types=1);

// Finishes the pages of phpDocumentor, which reports success also when a doc is wrong. It fails for
// a listed error and for a missing class. phpDocumentor also leaves {@see ...} in the first
// sentence of a doc as text, so this makes links of them, and fails for a target that is not there.

$arguments = array_slice($argv ?? [], 1);
if (count($arguments) !== 2) {
    fwrite(STDERR, "Usage: php tools/reference-links.php <folder of the code> <folder of the site>\n");
    exit(2);
}
[$code, $site] = $arguments;

/** @return array<string, string> the content of each file with this ending, by path */
$read = static function (string $folder, string $ending): array {
    $files = [];
    $inside = new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($inside) as $path => $file) {
        if (is_string($path) && str_ends_with($path, $ending)) {
            $files[substr($path, strlen($folder) + 1)] = (string) file_get_contents($path);
        }
    }
    ksort($files);

    return $files;
};

$problems = [];
$pages = $read($site, '.html');
$errors = $pages['reports/errors.html'] ?? '';
if (!str_contains($errors, 'No errors have been found in this project.')) {
    preg_match_all('~<h3><abbr title="([^"]+)"|<td[^>]*>([^<]*)</td>~', $errors, $found);
    $texts = array_filter(
        [...$found[1], ...$found[2]],
        static fn(string $text): bool => $text !== '',
    );
    $problems[] = 'phpDocumentor lists errors: ' . html_entity_decode(implode(' ', $texts));
}

$expected = [];
foreach (array_keys($read($code, '.php')) as $file) {
    if (!str_starts_with($file, 'Internal/')) {
        $expected[] = 'Permit-' . str_replace('/', '-', substr($file, 0, -4));
    }
}
$classes = [];
foreach ($pages as $path => $page) {
    if (str_starts_with($path, 'classes/')) {
        $classes[basename($path, '.html')] = $page;
    }
}
foreach (array_diff($expected, array_keys($classes)) as $missing) {
    $problems[] = "The class {$missing} has no page.";
}
foreach (array_diff(array_keys($classes), $expected) as $extra) {
    $problems[] = "The page {$extra} is of no public class. Delete {$site} and build it again.";
}

/** Returns the address and the text of a link, or null if the site has no such class or member. */
$target = static function (string $name) use ($classes): ?array {
    preg_match('~^\\\\?([\w\\\\]+)(?:::(\$?)(\w+)(\(\))?)?$~', $name, $parts);
    $end = '-' . str_replace('\\', '-', $parts[1] ?? '');
    $matches = array_filter(
        array_keys($classes),
        static fn(string $class): bool => str_ends_with('-' . $class, $end),
    );
    if (count($matches) !== 1) {
        return null;
    }
    $class = reset($matches);
    $short = substr((string) strrchr($class, '-'), 1);
    if (!isset($parts[3])) {
        return ["classes/{$class}.html", $short];
    }
    $kinds = ($parts[4] ?? '') !== '' ? ['method'] : ['property', 'constant', 'enumcase'];
    foreach ($kinds as $kind) {
        if (str_contains($classes[$class], " id=\"{$kind}_{$parts[3]}\"")) {
            return ["classes/{$class}.html#{$kind}_{$parts[3]}", $short . strstr($name, '::')];
        }
    }

    return null;
};
foreach ($pages as $path => $page) {
    $linked = preg_replace_callback(
        '~\{@(?:see|link)\s+([^\s}]+)\s*\}~',
        static function (array $tag) use ($target, $path, &$problems): string {
            $link = $target($tag[1]);
            if ($link === null) {
                $problems[$tag[1]] ??= "{$path} links {$tag[1]}, which has no page.";

                return $tag[0];
            }

            return "<a href=\"{$link[0]}\">{$link[1]}</a>";
        },
        $page,
    );
    if ($linked !== $page) {
        file_put_contents("{$site}/{$path}", $linked);
    }
}

// The search shows the same sentences as text.
$index = "{$site}/js/searchIndex.js";
file_put_contents($index, preg_replace(
    '~\\\\u007B\\\\u0040(?:see|link)\\\\u0020(.+?)\\\\u007D~',
    '$1',
    (string) file_get_contents($index),
));

if ($problems !== []) {
    fwrite(STDERR, implode("\n", $problems) . "\n");
    exit(1);
}
printf("The reference has %d classes.\n", count($classes));
