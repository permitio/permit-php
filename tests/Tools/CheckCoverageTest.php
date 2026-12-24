<?php

declare(strict_types=1);

namespace Permit\Tests\Tools;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The gate of CI fails for low coverage, and also for a report that is no use. */
final class CheckCoverageTest extends TestCase
{
    private const string TOOL = __DIR__ . '/../../tools/check-coverage.php';

    private string $report = '';

    protected function setUp(): void
    {
        $this->report = (string) tempnam(sys_get_temp_dir(), 'clover');
    }

    protected function tearDown(): void
    {
        unlink($this->report);
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function reports(): iterable
    {
        yield 'enough' => [
            self::clover(['src/Permit.php' => [2_000, 1_900]]),
            0,
            '95.00% of 2000 lines',
        ];
        yield 'one line too few' => [
            self::clover(['src/Permit.php' => [2_000, 1_899], 'src/Page.php' => [10, 10]]),
            1,
            'less than 95%',
        ];
        yield 'enough only with the generated models' => [
            self::clover([
                'src/Permit.php' => [2_000, 1_000],
                'src/Model/UserRead.php' => [90_000, 90_000],
            ]),
            1,
            'src/Permit.php: 1000 of 2000 lines are not covered',
        ];
        yield 'the base class of the models is not generated' => [
            self::clover(['src/Permit.php' => [1_999, 1_999], 'src/Model.php' => [1, 1]]),
            0,
            '100.00% of 2000 lines',
        ];
        yield 'a report of a part of the SDK' => [
            self::clover(['src/Permit.php' => [1_999, 1_999]]),
            1,
            'has only 1999 lines',
        ];
        yield 'an empty report' => [self::clover([]), 1, 'has only 0 lines'];
        yield 'no report' => ['no XML', 1, 'is no Clover report'];
        yield 'another file' => ['<html><body/></html>', 1, 'is no Clover report'];
    }

    #[Test]
    #[DataProvider('reports')]
    public function decides(string $report, int $status, string $says): void
    {
        file_put_contents($this->report, $report);

        [$code, $output] = self::tool([$this->report]);

        self::assertStringContainsString($says, $output);
        self::assertSame($status, $code);
    }

    #[Test]
    public function needsTheNameOfAReport(): void
    {
        [$code, $output] = self::tool([]);

        self::assertStringContainsString('Usage: ', $output);
        self::assertSame(2, $code);
    }

    /** @param array<string, array{int, int}> $files The lines of each file, and those covered */
    private static function clover(array $files): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><coverage generated="1"><project>';
        foreach ($files as $name => [$lines, $covered]) {
            // The class has metrics of its own, which count the same lines once more.
            $metrics = "<metrics statements=\"{$lines}\" coveredstatements=\"{$covered}\"/>";
            $xml .= "<package name=\"Permit\"><file name=\"/build/{$name}\"><class name=\"A\">"
                . "{$metrics}</class>{$metrics}</file></package>";
        }

        return "{$xml}<metrics files=\"1\" statements=\"7\" coveredstatements=\"7\"/></project>"
            . '</coverage>';
    }

    /**
     * @param list<string> $arguments
     * @return array{int, string}
     */
    private static function tool(array $arguments): array
    {
        $process = proc_open(
            [PHP_BINARY, self::TOOL, ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertNotFalse($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

        return [proc_close($process), $output];
    }
}
