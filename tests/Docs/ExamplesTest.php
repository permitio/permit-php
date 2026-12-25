<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

use Permit\Permit;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** The programs in examples/. Each one ends with a comment that shows what it prints. */
final class ExamplesTest extends ProgramTestCase
{
    /** @return array<string, array{string}> */
    public static function examples(): array
    {
        $names = array_map(
            static fn(string $file): string => basename($file, '.php'),
            self::files(self::ROOT . '/examples/*.php'),
        );

        return array_combine($names, array_map(static fn(string $name): array => [$name], $names));
    }

    #[Test]
    #[DataProvider('examples')]
    public function anExamplePrintsWhatItsLastCommentShows(string $name): void
    {
        $file = self::ROOT . "/examples/{$name}.php";
        [, $output] = [...explode("\n// Output:\n", (string) file_get_contents($file), 2), ''];
        self::assertNotSame('', $output, 'The example does not show its output.');

        $printed = $this->play([$file], ExampleCases::all()[$name] ?? [], environment: [
            'REPORTS_TOKEN' => Values::SECRET,
        ]);

        self::assertSame(preg_replace('/^\/\/ /m', '', $output), $printed);
    }

    #[Test]
    public function everyServiceHasAnExample(): void
    {
        $names = ['check'];
        foreach ((new \ReflectionClass(Permit::class))->getMethods() as $method) {
            $type = $method->isPublic() ? (string) $method->getReturnType() : '';
            if (str_starts_with($type, 'Permit\Service\\')) {
                $words = preg_replace('/(?=[A-Z])/', '-', $method->getName());
                $names[] = strtolower((string) $words);
            }
        }

        self::assertEqualsCanonicalizing($names, array_keys(self::examples()));
    }
}
