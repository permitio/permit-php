<?php

declare(strict_types=1);

namespace Permit\Tests\Tools;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/** The API reference fails for a wrong doc, and has a link for each {@see ...} in it. */
final class ReferenceLinksTest extends TestCase
{
    private const string TOOL = __DIR__ . '/../../tools/reference-links.php';
    private const string CLEAN = '<div>No errors have been found in this project.</div>';

    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/reference-' . bin2hex(random_bytes(8));
        $this->write([
            'src/Permit.php' => '',
            'src/Service/UsersService.php' => '',
            'src/Model/UserRead.php' => '',
            'src/Internal/Version.php' => '',
            'site/reports/errors.html' => self::CLEAN,
            'site/js/searchIndex.js' => '{}',
            'site/classes/Permit-Permit.html' => '<h4 id="method_users"></h4>',
            'site/classes/Permit-Service-UsersService.html' => '<h4 id="method_get"></h4>'
                . '<h4 id="constant_MOST"></h4>',
            'site/classes/Permit-Model-UserRead.html' => '<h4 id="property_key"></h4>',
        ]);
    }

    protected function tearDown(): void
    {
        $inside = new RecursiveDirectoryIterator($this->folder, FilesystemIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($inside, RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            if ($file instanceof SplFileInfo) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
        }
        rmdir($this->folder);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function links(): iterable
    {
        yield 'a class' => ['{@see UserRead}', 'Permit-Model-UserRead.html', 'UserRead'];
        yield 'a method' => [
            '{@see Permit::users()}',
            'Permit-Permit.html#method_users',
            'Permit::users()',
        ];
        yield 'a method with the whole name' => [
            '{@see \Permit\Service\UsersService::get()}',
            'Permit-Service-UsersService.html#method_get',
            'UsersService::get()',
        ];
        yield 'a method with a part of the name' => [
            '{@see Service\UsersService::get()}',
            'Permit-Service-UsersService.html#method_get',
            'UsersService::get()',
        ];
        yield 'a property' => [
            "{@see\n UserRead::\$key}",
            'Permit-Model-UserRead.html#property_key',
            'UserRead::$key',
        ];
        yield 'a constant' => [
            '{@link UsersService::MOST}',
            'Permit-Service-UsersService.html#constant_MOST',
            'UsersService::MOST',
        ];
    }

    #[Test]
    #[DataProvider('links')]
    public function linksWhatADocNames(string $tag, string $page, string $text): void
    {
        $this->write(['site/index.html' => "<p>As {$tag} does.</p>"]);

        [$code, $output] = $this->tool();

        self::assertSame("The reference has 3 classes.\n", $output);
        self::assertSame(0, $code);
        self::assertSame(
            "<p>As <a href=\"classes/{$page}\">{$text}</a> does.</p>",
            file_get_contents("{$this->folder}/site/index.html"),
        );
    }

    #[Test]
    public function showsTheNameAloneInTheSearch(): void
    {
        $index = '{"summary": "As\u0020\u007B\u0040see\u0020UserRead\u007D\u0020does."}';
        $this->write(['site/js/searchIndex.js' => $index]);

        self::assertSame(0, $this->tool()[0]);
        self::assertSame(
            '{"summary": "As\u0020UserRead\u0020does."}',
            file_get_contents("{$this->folder}/site/js/searchIndex.js"),
        );
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function problems(): iterable
    {
        yield 'an error of phpDocumentor' => [
            ['site/reports/errors.html' => '<h3><abbr title="src/Permit.php">Permit.php</abbr></h3>'
                . '<td class="cell">ERROR</td><td class="cell">22</td>'
                . '<td class="cell">Tag &quot;@return&quot; has error</td>'],
            'phpDocumentor lists errors: src/Permit.php ERROR 22 Tag "@return" has error',
        ];
        yield 'no report of phpDocumentor' => [
            ['site/reports/errors.html' => ''],
            'phpDocumentor lists errors: ',
        ];
        yield 'a class without a page' => [
            ['src/Page.php' => ''],
            'The class Permit-Page has no page.',
        ];
        yield 'an internal class with a page' => [
            ['site/classes/Permit-Internal-Version.html' => ''],
            'The page Permit-Internal-Version is of no public class.',
        ];
        yield 'an unknown class' => [
            ['site/index.html' => '{@see Users}'],
            'index.html links Users, which has no page.',
        ];
        yield 'an unknown method' => [
            ['site/index.html' => '{@see Permit::key()}'],
            'index.html links Permit::key(), which has no page.',
        ];
        yield 'a method that is named as a property' => [
            ['site/index.html' => '{@see Permit::$users}'],
            'index.html links Permit::$users, which has no page.',
        ];
        yield 'a name that two classes have' => [
            [
                'src/Filter/UserRead.php' => '',
                'site/classes/Permit-Filter-UserRead.html' => '',
                'site/index.html' => '{@see UserRead}',
            ],
            'index.html links UserRead, which has no page.',
        ];
        yield 'a part of a name' => [
            ['site/index.html' => '{@see Read}'],
            'index.html links Read, which has no page.',
        ];
    }

    /** @param array<string, string> $files */
    #[Test]
    #[DataProvider('problems')]
    public function failsForWhatIsWrong(array $files, string $says): void
    {
        $this->write($files);

        [$code, $output] = $this->tool();

        self::assertStringContainsString($says, $output);
        self::assertSame(1, $code);
    }

    /** @param array<string, string> $files The content of each file, by its path */
    private function write(array $files): void
    {
        foreach ($files as $path => $content) {
            $file = "{$this->folder}/{$path}";
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), recursive: true);
            }
            file_put_contents($file, $content);
        }
    }

    /** @return array{int, string} */
    private function tool(): array
    {
        $process = proc_open(
            [PHP_BINARY, self::TOOL, "{$this->folder}/src", "{$this->folder}/site"],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertNotFalse($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

        return [proc_close($process), $output];
    }
}
