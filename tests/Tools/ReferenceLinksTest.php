<?php

declare(strict_types=1);

namespace Permit\Tests\Tools;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** The site fails for a wrong doc and a broken link, and has a link for each {@see ...}. */
final class ReferenceLinksTest extends ToolTestCase
{
    /** What each page starts with, in a folder of the site. */
    private const string PAGE = '<base href="../">';
    private const string CLEAN = '<div>No errors have been found in this project.</div>';
    /** The place in the menu that the start page has. */
    private const string MENU = '<a href="index.html" class="-active">Start</a>';
    private const string SECURITY = '<a href="guide/security.html" class="-active">Security</a>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->write([
            'src/Permit.php' => '',
            'src/Service/UsersService.php' => '',
            'src/Model/UserRead.php' => '',
            'src/Internal/Version.php' => '',
            'site/reports/errors.html' => self::PAGE . self::CLEAN,
            'site/js/searchIndex.js' => '{}',
            'site/guide/index.html' => self::PAGE . self::MENU,
            'site/classes/Permit-Permit.html' => self::PAGE . '<h4 id="method_users"></h4>',
            'site/classes/Permit-Service-UsersService.html' => self::PAGE
                . '<h4 id="method_get"></h4><h4 id="constant_MOST"></h4>',
            'site/classes/Permit-Model-UserRead.html' => self::PAGE . '<h4 id="property_key"></h4>',
        ]);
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
        $this->write(['site/namespaces/permit.html' => self::PAGE . "<p>As {$tag} does.</p>"]);

        self::assertSame([0, "The reference has 3 classes.\n"], $this->finish());
        self::assertSame(
            self::PAGE . "<p>As <a href=\"classes/{$page}\">{$text}</a> does.</p>",
            $this->read('site/namespaces/permit.html'),
        );
    }

    #[Test]
    public function showsTheNameAloneInTheSearch(): void
    {
        $index = '{"summary": "As\u0020\u007B\u0040see\u0020UserRead\u007D\u0020does."}';
        $this->write(['site/js/searchIndex.js' => $index]);

        self::assertSame(0, $this->finish()[0]);
        self::assertSame(
            '{"summary": "As\u0020UserRead\u0020does."}',
            $this->read('site/js/searchIndex.js'),
        );
    }

    #[Test]
    public function showsTheCodeOfAFirstSentence(): void
    {
        $page = self::PAGE . '<p class="phpdocumentor-summary">As `a-&gt;b` or `c`.</p>'
            . "<dd>As\n`d`.</dd><p>`e`</p>";
        $this->write(['site/namespaces/permit.html' => $page]);

        self::assertSame(0, $this->finish()[0]);
        self::assertSame(
            self::PAGE . '<p class="phpdocumentor-summary">As <code>a-&gt;b</code> or '
                . "<code>c</code>.</p><dd>As\n<code>d</code>.</dd><p>`e`</p>",
            $this->read('site/namespaces/permit.html'),
        );
    }

    #[Test]
    public function makesTheReadmeTheStartPage(): void
    {
        $this->write([
            'site/index.html' => 'The packages',
            'site/guide/security.html' => self::PAGE . self::SECURITY,
        ]);

        self::assertSame(0, $this->finish()[0]);
        self::assertSame('<base href="./">' . self::MENU, $this->read('site/index.html'));
        self::assertFileDoesNotExist("{$this->folder}/site/guide/index.html");
    }

    #[Test]
    public function givesTheHeadingsOfAGuideTheirNamesOnGitHub(): void
    {
        $section = "<section class=\"section \" id=\"%s\">\n<h2>%s</h2></section>";
        $page = self::PAGE . self::SECURITY . '%s<a href="%s#sync--co"></a>';
        $headings = [
            'sync-co' => 'Sync &amp; <code>Co</code>',
            'list-1' => 'List_all()',
            'list-2' => 'List_all',
        ];
        $names = ['sync--co', 'list_all', 'list_all-1'];
        $texts = array_values($headings);
        $write = static fn(string $name, string $text): string => sprintf($section, $name, $text);
        $before = implode('', array_map($write, array_keys($headings), $texts));
        $this->write(['site/guide/security.html' => sprintf($page, $before, '')]);

        self::assertSame([0, "The reference has 3 classes.\n"], $this->finish());
        self::assertSame(
            sprintf($page, implode('', array_map($write, $names, $texts)), 'guide/security.html'),
            $this->read('site/guide/security.html'),
        );
    }

    #[Test]
    public function linksTheSiteFromAGuideWithoutItsAddress(): void
    {
        $page = self::PAGE . self::SECURITY . "<p><code>a</code>\n, <a href=\"%sindex.html\">b</a></p>";
        $site = 'https://permitio.github.io/permit-php/';
        $this->write(['site/guide/security.html' => sprintf($page, $site)]);

        self::assertSame(0, $this->finish()[0]);
        self::assertSame(
            str_replace("</code>\n", '</code>', sprintf($page, '')),
            $this->read('site/guide/security.html'),
        );
    }

    #[Test]
    public function leavesOutTheEmptyDiagram(): void
    {
        $this->write(['site/graphs/classes.html' => '<img src="none.svg">']);

        self::assertSame(0, $this->finish()[0]);
        self::assertFileDoesNotExist("{$this->folder}/site/graphs/classes.html");
    }

    #[Test]
    public function failsWithoutAStartPage(): void
    {
        unlink("{$this->folder}/site/guide/index.html");

        self::assertSame([1, "The site has no start page.\n"], $this->finish());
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
            ['site/files/a.html' => '{@see Users}'],
            'files/a.html links Users, which has no page.',
        ];
        yield 'an unknown method' => [
            ['site/files/a.html' => '{@see Permit::key()}'],
            'files/a.html links Permit::key(), which has no page.',
        ];
        yield 'a method that is named as a property' => [
            ['site/files/a.html' => '{@see Permit::$users}'],
            'files/a.html links Permit::$users, which has no page.',
        ];
        yield 'a name that two classes have' => [
            [
                'src/Filter/UserRead.php' => '',
                'site/classes/Permit-Filter-UserRead.html' => '',
                'site/files/a.html' => '{@see UserRead}',
            ],
            'files/a.html links UserRead, which has no page.',
        ];
        yield 'a part of a name' => [
            ['site/files/a.html' => '{@see Read}'],
            'files/a.html links Read, which has no page.',
        ];
        yield 'a guide that the menu leaves out' => [
            ['site/guide/security.html' => self::PAGE . self::MENU],
            'The menu has no link to guide/security.html.',
        ];
        yield 'a page with another base' => [
            ['site/files/a.html' => '<base href="./">'],
            'The base of the links in files/a.html is not ../.',
        ];
        yield 'a link to a missing page' => [
            ['site/files/a.html' => '<a href="classes/None.html">'],
            'files/a.html links classes/None.html, which is not there.',
        ];
        yield 'a link to a missing place in a page' => [
            ['site/files/a.html' => '<a href="classes/Permit-Permit.html#method_none">'],
            'files/a.html links classes/Permit-Permit.html#method_none, which is not there.',
        ];
        yield 'a missing script' => [
            ['site/files/a.html' => '<script src="js/none.js">'],
            'files/a.html links js/none.js, which is not there.',
        ];
    }

    /** @param array<string, string> $files */
    #[Test]
    #[DataProvider('problems')]
    public function failsForWhatIsWrong(array $files, string $says): void
    {
        $this->write($files);

        [$code, $output] = $this->finish();

        self::assertStringContainsString($says, $output);
        self::assertSame(1, $code);
    }

    /** @return array{int, string} */
    private function finish(): array
    {
        return $this->runTool(
            'reference-links.php',
            "{$this->folder}/src",
            "{$this->folder}/site",
        );
    }
}
