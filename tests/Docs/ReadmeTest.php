<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

use Permit\ClientOptions;
use Permit\Exception\FieldError;
use Permit\Permit;
use Permit\Tests\Support\Certificate;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The code of the README, of the pages in docs/ and of the comments in src/, and what the pages say
 * about the SDK.
 */
final class ReadmeTest extends ProgramTestCase
{
    /** Shows how to write a test, so PHPUnit runs it. */
    private const string SAMPLE_OF_A_TEST = 'docs/adding-operations.md: The test';

    /** @var string The folder of an application, which has the SDK in vendor/ */
    private string $folder;

    #[Before]
    protected function createFolder(): void
    {
        $this->folder = sys_get_temp_dir() . '/permit-php-' . bin2hex(random_bytes(8));
        mkdir("{$this->folder}/vendor", recursive: true);
        $this->write('vendor/autoload.php', '<?php return require '
            . var_export(realpath(self::ROOT . '/vendor/autoload.php'), true) . ';');
    }

    #[After]
    protected function deleteFolder(): void
    {
        array_map(unlink(...), self::files("{$this->folder}/*.*"));
        unlink("{$this->folder}/vendor/autoload.php");
        rmdir("{$this->folder}/vendor");
        rmdir($this->folder);
    }

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        $pages = ['README.md'];
        foreach (self::files(self::ROOT . '/docs/*.md') as $path) {
            $pages[] = 'docs/' . basename($path);
        }

        return array_combine($pages, array_map(static fn(string $page): array => [$page], $pages));
    }

    /** @return iterable<string, array{string, SampleCase}> */
    public static function cases(): iterable
    {
        $samples = self::samples();
        foreach (SampleCases::all() as $name => $cases) {
            foreach ($cases as $index => $case) {
                yield "{$name} #{$index}" => [$samples[$name] ?? '', $case];
            }
        }
    }

    #[Test]
    #[DataProvider('cases')]
    public function aSampleDoesWhatThePageSays(string $code, SampleCase $case): void
    {
        self::assertNotSame('', $code, 'Nothing has this sample.');
        $certificate = null;
        if ($case->https) {
            $this->write('certificates.pem', Certificate::create());
            $certificate = "{$this->folder}/certificates.pem";
        }
        $this->write('sample.php', str_starts_with($code, '<?php')
            ? $code
            : "<?php declare(strict_types=1); {$case->imports}\n{$code}");
        $this->write('run.php', "<?php require __DIR__ . '/vendor/autoload.php'; {$case->before}\n"
            . "\$returned = require __DIR__ . '/sample.php';\n{$case->after}");

        $printed = $this->play(["{$this->folder}/run.php"], $case->exchanges, $certificate);

        self::assertSame($case->output, $printed);
    }

    #[Test]
    public function theSampleOfATestPasses(): void
    {
        $this->write('SampleTest.php', '<?php'
            . ' use Permit\Tests\Support\{ServiceTestCase, StubServer};'
            . ' use PHPUnit\Framework\Attributes\Test;'
            . ' final class SampleTest extends ServiceTestCase {'
            . " private const string USER = '" . self::user('a b') . "';\n"
            . self::samples()[self::SAMPLE_OF_A_TEST] . '}');

        $printed = Program::run([
            self::ROOT . '/vendor/bin/phpunit',
            '--no-configuration',
            '--bootstrap',
            self::ROOT . '/vendor/autoload.php',
            "{$this->folder}/SampleTest.php",
        ], []);

        self::assertStringContainsString('OK (1 test,', $printed);
    }

    #[Test]
    public function everySampleRuns(): void
    {
        self::assertEqualsCanonicalizing(
            array_keys(self::samples()),
            [...array_keys(SampleCases::all()), self::SAMPLE_OF_A_TEST],
        );
    }

    #[Test]
    #[DataProvider('pages')]
    public function everyCodeBlockNamesItsLanguage(string $page): void
    {
        $languages = (new MarkdownPage(self::ROOT . "/{$page}"))->languages;

        self::assertSame([], array_diff($languages, ['php', 'sh', 'yaml']));
    }

    /** The site shows an indented block as plain text, and only one block of a comment runs. */
    #[Test]
    public function everyCodeOfACommentIsOneBlockOfPhp(): void
    {
        $wrong = array_filter(DocComments::all(), static function (string $text): bool {
            $prose = preg_replace('/^```php\n.*?^```$/ms', '', $text, limit: 1);

            return preg_match('/^```|\A(?:(?!^@).)*^ {4}/ms', (string) $prose) === 1;
        });

        self::assertSame([], $wrong);
    }

    #[Test]
    #[DataProvider('pages')]
    public function everyLinkLeadsSomewhere(string $page): void
    {
        $path = self::ROOT . "/{$page}";
        $broken = array_filter(
            (new MarkdownPage($path))->links,
            static function (string $link) use ($path): bool {
                if (str_starts_with($link, 'https://')) {
                    return false;
                }
                [$file, $anchor] = [...explode('#', $link, 2), ''];
                $target = $file === '' ? $path : \dirname($path) . "/{$file}";

                return !file_exists($target) || (
                    $anchor !== ''
                    && !\in_array($anchor, (new MarkdownPage($target))->anchors, true)
                );
            },
        );

        self::assertSame([], $broken);
    }

    #[Test]
    public function theReadmeNamesEverySetting(): void
    {
        $settings = self::section('## Settings', '### Log');
        foreach ([Permit::class, ClientOptions::class] as $class) {
            foreach ((new \ReflectionMethod($class, '__construct'))->getParameters() as $setting) {
                self::assertStringContainsString("`{$setting->getName()}`", $settings);
            }
        }
    }

    #[Test]
    public function theSymfonyServiceNamesArgumentsOfTheClient(): void
    {
        preg_match_all('/^ +\$(\w+): /m', self::section('**Symfony.**', '- **PHP-FPM**'), $names);
        $parameters = array_map(
            static fn(\ReflectionParameter $parameter): string => $parameter->getName(),
            (new \ReflectionMethod(Permit::class, '__construct'))->getParameters(),
        );

        self::assertSame(['apiKey', 'pdpUrl'], $names[1]);
        self::assertSame([], array_diff($names[1], $parameters));
    }

    #[Test]
    public function theReadmeNamesEveryException(): void
    {
        $table = self::section('## When a call fails', '### Time limits and repeats');
        foreach (self::files(self::ROOT . '/src/Exception/*.php') as $file) {
            $name = basename($file, '.php');
            if ("Permit\\Exception\\{$name}" !== FieldError::class) {
                self::assertStringContainsString("`{$name}`", $table);
            }
        }
    }

    /** @return array<string, string> The code by page and heading, or by class and method */
    private static function samples(): array
    {
        $samples = [];
        foreach (array_keys(self::pages()) as $page) {
            foreach ((new MarkdownPage(self::ROOT . "/{$page}"))->samples as $heading => $code) {
                $samples["{$page}: {$heading}"] = $code;
            }
        }
        foreach (DocComments::samples() as $name => $code) {
            $samples["src: {$name}"] = $code;
        }

        return $samples;
    }

    private static function user(string $key): string
    {
        $step = SampleReply::to('GET /v2/facts/p/e/users/x', ['key' => $key]);

        return explode("\r\n\r\n", (string) base64_decode((string) $step[0][1], true), 2)[1];
    }

    /** Returns the text of the README between two others. */
    private static function section(string $start, string $end): string
    {
        $readme = (string) file_get_contents(self::ROOT . '/README.md');
        $from = strpos($readme, $start);
        self::assertNotFalse($from);
        $to = strpos($readme, $end, $from);
        self::assertNotFalse($to);

        return substr($readme, $from, $to - $from);
    }

    private function write(string $name, string $text): void
    {
        file_put_contents("{$this->folder}/{$name}", $text);
    }
}
