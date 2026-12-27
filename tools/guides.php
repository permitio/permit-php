<?php

declare(strict_types=1);

// Writes the guides in the form that phpDocumentor needs. The README becomes the start page.
// phpDocumentor drops a link that it can't resolve, so each link gets a whole address: that of the
// page on the site, or for a file that is not on the site, its address on GitHub at the tag of this
// version. tools/reference-links.php finishes the pages. This fails for a link to a missing file.

use Permit\Internal\Version;

$arguments = array_slice($argv ?? [], 1);
if (count($arguments) !== 2) {
    fwrite(STDERR, "Usage: php tools/guides.php <folder of the repository> <folder of the guides>\n");
    exit(2);
}
[$root, $folder] = $arguments;
require "{$root}/src/Internal/Version.php";

const SITE = 'https://permitio.github.io/permit-php/';
const GITHUB = 'https://github.com/permitio/permit-php';

/** @return list<string> the paths of the Markdown files in a folder */
$guides = static function (string $folder): array {
    $paths = glob("{$folder}/*.md");

    return $paths === false ? [] : $paths;
};

$pages = [
    'README.md' => 'index',
    'MIGRATION.md' => 'migration',
    'CHANGELOG.md' => 'changelog',
    'SECURITY.md' => 'security',
];
foreach ($guides("{$root}/docs") as $path) {
    $name = basename($path, '.md');
    // This guide is for contributors.
    if ($name !== 'adding-operations') {
        $pages["docs/{$name}.md"] = $name;
    }
}

$problems = [];
$address = static function (string $link, string $page) use ($root, $pages, &$problems): string {
    // The changelog has whole addresses, because the page of a release on GitHub shows its text.
    $path = (string) preg_replace('~^' . GITHUB . '/(?:blob|tree)/main/~', '/', $link);
    if (preg_match('~^[a-z]+:~', $path) === 1) {
        return $link;
    }
    [$path, $heading] = [...explode('#', $path, 2), ''];
    $file = realpath(match (true) {
        $path === '' => "{$root}/{$page}",
        $path[0] === '/' => $root . $path,
        default => dirname("{$root}/{$page}") . "/{$path}",
    });
    if ($file === false) {
        $problems[] = "{$page} links {$link}, which is not there.";

        return $link;
    }
    $name = substr($file, strlen((string) realpath($root)) + 1);
    $to = isset($pages[$name])
        ? SITE . ($name === 'README.md' ? 'index.html' : "guide/{$pages[$name]}.html")
        : GITHUB . (is_dir($file) ? '/tree/' : '/blob/') . Version::NUMBER . "/{$name}";

    return $heading === '' ? $to : "{$to}#{$heading}";
};

if (!is_dir($folder)) {
    mkdir($folder, recursive: true);
}
array_map(unlink(...), $guides($folder));
foreach ($pages as $page => $name) {
    $isCode = false;
    $lines = explode("\n", (string) file_get_contents("{$root}/{$page}"));
    foreach ($lines as $number => $line) {
        if (preg_match('/^ *```/', $line) === 1) {
            $isCode = !$isCode;
        } elseif (!$isCode) {
            $lines[$number] = preg_replace_callback(
                '~\]\(\K[^)\s]+(?=\))|^\[[^\]]+\]: \K\S+~',
                static fn(array $link): string => $address($link[0], $page),
                $line,
            );
        }
    }
    file_put_contents("{$folder}/{$name}.md", implode("\n", $lines));
}

if ($problems !== []) {
    fwrite(STDERR, implode("\n", $problems) . "\n");
    exit(1);
}
