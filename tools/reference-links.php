<?php

declare(strict_types=1);

// Finishes the pages of phpDocumentor, which reports success also when a doc is wrong. It fails for
// a listed error, for a missing class, and for a link inside the site that leads nowhere.
// phpDocumentor also leaves {@see ...} and `...` in the first sentence of a doc as text, so this
// makes links and code of them, and fails for a target that is not there. Of the guides, it makes
// the README the start page, and gives each heading the name that it has on GitHub.

const SITE = 'https://permitio.github.io/permit-php/';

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

// The guides, which tools/guides.php prepares. Their links have whole addresses.
if (isset($pages['guide/index.html'])) {
    $start = str_replace('<base href="../">', '<base href="./">', $pages['guide/index.html']);
    $pages['index.html'] = $start;
    unset($pages['guide/index.html']);
    unlink("{$site}/guide/index.html");
} else {
    $problems[] = 'The site has no start page.';
}
foreach ($pages as $path => $page) {
    if ($path !== 'index.html' && !str_starts_with($path, 'guide/')) {
        continue;
    }
    if (!str_contains($page, "<a href=\"{$path}\" class=\"-active\">")) {
        $problems[] = "The menu has no link to {$path}.";
    }
    $names = [];
    $pages[$path] = (string) preg_replace_callback(
        '~(<section class="section " id=")[^"]*("\s*>\s*<h\d>)(.*?)(?=</h\d>)~s',
        static function (array $heading) use (&$names): string {
            $text = strtolower(html_entity_decode(strip_tags($heading[3])));
            $name = str_replace(' ', '-', (string) preg_replace('/[^a-z0-9 _-]/', '', $text));
            $names[$name] = ($names[$name] ?? -1) + 1;
            $number = $names[$name] === 0 ? '' : "-{$names[$name]}";

            return $heading[1] . $name . $number . $heading[2] . $heading[3];
        },
        str_replace(
            // phpDocumentor ends the line after these, which shows as a space before a comma.
            ["</code>\n", "</strong>\n", "</em>\n", 'href="' . SITE, 'href="#'],
            ['</code>', '</strong>', '</em>', 'href="', "href=\"{$path}#"],
            $page,
        ),
    );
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
    $page = (string) preg_replace_callback(
        '~(?:<p class="phpdocumentor-summary">|<dd>)\K.*?(?=</p>|</dd>)~s',
        static fn(array $sentence): string
            => (string) preg_replace('/`([^`<]+)`/', '<code>$1</code>', $sentence[0]),
        $page,
    );
    $pages[$path] = (string) preg_replace_callback(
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
    file_put_contents("{$site}/{$path}", $pages[$path]);
}

// phpDocumentor draws the diagram of this page only with another program. No page links to it.
if (isset($pages['graphs/classes.html'])) {
    unlink("{$site}/graphs/classes.html");
    unset($pages['graphs/classes.html']);
}

// Each page names the root of the site as the base of its links.
foreach ($pages as $path => $page) {
    $root = str_contains($path, '/') ? str_repeat('../', substr_count($path, '/')) : './';
    if (!str_contains($page, "<base href=\"{$root}\">")) {
        $problems[] = "The base of the links in {$path} is not {$root}.";
    }
    preg_match_all('~<(?!base )[^>]*\s(?:href|src)="(?![a-z]+:|//)([^"]*)"~', $page, $links);
    foreach (array_unique($links[1]) as $link) {
        [$to, $name] = [...explode('#', html_entity_decode($link), 2), ''];
        $to = $to === '' ? 'index.html' : $to;
        $isThere = $name === ''
            ? is_file("{$site}/{$to}")
            : str_contains($pages[$to] ?? '', " id=\"{$name}\"");
        if (!$isThere) {
            $problems[] = "{$path} links {$link}, which is not there.";
        }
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
