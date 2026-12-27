<?php

declare(strict_types=1);

namespace Permit\Tests\Tools;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** The guides of the site are the Markdown files of the repository, with links that work there. */
final class GuidesTest extends ToolTestCase
{
    private const string SITE = 'https://permitio.github.io/permit-php/';
    private const string GITHUB = 'https://github.com/permitio/permit-php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->write([
            'src/Internal/Version.php' => "<?php\n\nnamespace Permit\\Internal;\n\n"
                . "final class Version\n{\n    public const string NUMBER = '9.8.7';\n}\n",
            'README.md' => '# Start',
            'MIGRATION.md' => '# Migration guide',
            'CHANGELOG.md' => '# Changelog',
            'SECURITY.md' => '# Security',
            'CONTRIBUTING.md' => '# Contributing',
            'docs/decisions.md' => '# Decisions',
            'docs/adding-operations.md' => '# Add an API operation',
            'examples/README.md' => '# Examples',
        ]);
    }

    #[Test]
    public function writesTheGuidesForUsers(): void
    {
        $this->write(['guides/old.md' => '# A guide that was removed']);

        self::assertSame([0, ''], $this->guides());
        self::assertSame(
            [
                '.',
                '..',
                'changelog.md',
                'decisions.md',
                'index.md',
                'migration.md',
                'security.md',
            ],
            scandir("{$this->folder}/guides"),
        );
        self::assertSame('# Start', $this->read('guides/index.md'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function links(): iterable
    {
        yield 'a guide' => ['[a](docs/decisions.md)', '[a](' . self::SITE . 'guide/decisions.html)'];
        yield 'a heading of a guide' => [
            '[a](MIGRATION.md#from-02)',
            '[a](' . self::SITE . 'guide/migration.html#from-02)',
        ];
        yield 'a heading of the page' => ['[a](#start)', '[a](' . self::SITE . 'index.html#start)'];
        yield 'a guide by its path from the root' => [
            '[a](/SECURITY.md)',
            '[a](' . self::SITE . 'guide/security.html)',
        ];
        yield 'a guide by its address on GitHub' => [
            '[a](' . self::GITHUB . '/blob/main/MIGRATION.md)',
            '[a](' . self::SITE . 'guide/migration.html)',
        ];
        yield 'a file that is not on the site' => [
            '[a](CONTRIBUTING.md)',
            '[a](' . self::GITHUB . '/blob/9.8.7/CONTRIBUTING.md)',
        ];
        yield 'a guide for contributors' => [
            '[a](docs/adding-operations.md)',
            '[a](' . self::GITHUB . '/blob/9.8.7/docs/adding-operations.md)',
        ];
        yield 'a folder' => ['[a](examples)', '[a](' . self::GITHUB . '/tree/9.8.7/examples)'];
        yield 'a link with its address below' => [
            "[a][b]\n\n[b]: docs/decisions.md",
            "[a][b]\n\n[b]: " . self::SITE . 'guide/decisions.html',
        ];
        yield 'two links in a line' => [
            '[a](SECURITY.md) and [b](CHANGELOG.md)',
            '[a](' . self::SITE . 'guide/security.html) and [b](' . self::SITE
                . 'guide/changelog.html)',
        ];
        yield 'another site' => ['[a](https://docs.permit.io/)', '[a](https://docs.permit.io/)'];
        yield 'code' => ["```md\n[a](none.md)\n```", "```md\n[a](none.md)\n```"];
    }

    #[Test]
    #[DataProvider('links')]
    public function givesEachLinkAWholeAddress(string $link, string $expected): void
    {
        $this->write(['README.md' => $link]);

        self::assertSame([0, ''], $this->guides());
        self::assertSame($expected, $this->read('guides/index.md'));
    }

    #[Test]
    public function readsALinkFromTheFolderOfItsPage(): void
    {
        $this->write(['docs/decisions.md' => '[a](../README.md)']);

        self::assertSame([0, ''], $this->guides());
        self::assertSame(
            '[a](' . self::SITE . 'index.html)',
            $this->read('guides/decisions.md'),
        );
    }

    #[Test]
    public function failsForALinkToAMissingFile(): void
    {
        $this->write(['docs/decisions.md' => '[a](README.md)', 'README.md' => '[a](docs/none.md)']);

        [$code, $output] = $this->guides();

        self::assertSame(1, $code);
        self::assertSame(
            "README.md links docs/none.md, which is not there.\n"
                . "docs/decisions.md links README.md, which is not there.\n",
            $output,
        );
    }

    /** @return array{int, string} */
    private function guides(): array
    {
        return $this->runTool('guides.php', $this->folder, "{$this->folder}/guides");
    }
}
