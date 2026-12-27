<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

/** A Markdown page of this repository. */
final readonly class MarkdownPage
{
    /** @var list<string> The names that a link to a heading can have */
    public array $anchors;

    /** @var list<string> The targets of all links */
    public array $links;

    /** @var array<string, string> The PHP samples, by heading, such as "Many objects (2)" */
    public array $samples;

    /** @var list<string> The language of each code block */
    public array $languages;

    public function __construct(string $path)
    {
        $heading = '';
        $prose = '';
        $anchors = $samples = $languages = [];
        /** @var array{indent: string, language: string}|null $block */
        $block = null;
        $code = '';
        foreach (explode("\n", rtrim((string) file_get_contents($path))) as $line) {
            if (preg_match('/\A( *)```(\w*)\z/', $line, $fence) === 1) {
                if ($block === null) {
                    $block = ['indent' => $fence[1], 'language' => $fence[2]];
                    $languages[] = $fence[2];
                    $code = '';
                    continue;
                }
                if ($block['language'] === 'php') {
                    $samples[self::name($heading, $samples)] = $code;
                }
                $block = null;
            } elseif ($block !== null) {
                $code .= substr($line, \strlen($block['indent'])) . "\n";
            } elseif (preg_match('/\A#+ (.+)\z/', $line, $title) === 1) {
                $heading = $title[1];
                $anchors[] = self::anchor($heading);
            } else {
                $prose .= "{$line}\n";
            }
        }
        preg_match_all('/\]\(([^)\s]+)\)|^\[[^\]]+\]: (\S+)/m', $prose, $links);
        $this->anchors = $anchors;
        $this->links = array_values(array_filter(
            [...$links[1], ...$links[2]],
            static fn(string $link): bool => $link !== '',
        ));
        $this->samples = $samples;
        $this->languages = $languages;
    }

    /** @param array<string, string> $before */
    private static function name(string $heading, array $before): string
    {
        $name = $heading;
        for ($number = 2; isset($before[$name]); ++$number) {
            $name = "{$heading} ({$number})";
        }

        return $name;
    }

    /** Returns the name that GitHub gives a heading. */
    private static function anchor(string $heading): string
    {
        $letters = (string) preg_replace('/[^a-z0-9 _-]/', '', strtolower($heading));

        return str_replace(' ', '-', $letters);
    }
}
