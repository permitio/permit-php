<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

use Permit\Exception\PermitException;
use Permit\LogEvent;
use Permit\Permit;
use Permit\Tests\Support\Unsupported;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Plays the wire cases that every SDK plays. The stub server of the spec kit compares the requests
 * and the result. The cases of one service: --filter 'plays@users\..*'
 */
final class ConformanceTest extends TestCase
{
    /** @var array<string, int> How many cases passed and failed, and were skipped, by reason */
    private static array $counts = ['passed' => 0, 'failed' => 0];

    /** @var array<int, string> What the logger of the client got */
    private array $logged = [];

    #[AfterClass]
    public static function printTheCounts(): void
    {
        $counts = [];
        foreach (self::$counts as $what => $count) {
            $counts[] = "{$count} {$what}";
        }
        fprintf(STDERR, "\nWire cases: %s\n", implode(', ', $counts));
    }

    #[Test]
    #[DataProviderExternal(Cases::class, 'ids')]
    public function plays(string $id): void
    {
        $stub = Stub::running();
        $case = new WireCase($stub->load($id));

        $result = $this->play($case, $stub);

        $sent = $case->canLeaveNullOut ? $stub->sent() : null;
        if ($sent !== null) {
            $given = self::withoutNull($case->args->body ?? null);
            $body = \is_array($given) ? (object) ['operations' => $given] : $given;
            self::assertEquals($body, $sent, "The SDK leaves out only the null of {$id}.");
            $result = ['unsupported' => 'null_left_out'];
        }
        $problems = $stub->verdict($result);
        $reason = $result['unsupported'] ?? null;
        $expected = Cases::skipped()[$id] ?? null;
        $what = match (true) {
            $problems !== [] || $reason !== $expected => 'failed',
            $expected !== null => "skipped as {$expected}",
            default => 'passed',
        };
        self::$counts[$what] = (self::$counts[$what] ?? 0) + 1;
        self::assertSame([], $problems);
        self::assertSame($expected, $reason, "tests/Conformance/skipped.txt says why {$id} is "
            . 'skipped, or does not have it if PHP can play it.');
    }

    /** @return array<string, mixed> The result, the error, or why PHP cannot make the call */
    private function play(WireCase $case, Stub $stub): array
    {
        $this->logged = [];
        $dispatcher = new Dispatcher(Cases::secrets(), function (LogEvent $event): void {
            array_push($this->logged, ...Result::shown($event));
        });
        $settings = [
            'api_key' => (object) ['$secret' => 'api_key'],
            'api_url' => $stub->api,
            'pdp_url' => $stub->pdp,
            ...(array) $case->client,
        ];
        $client = $result = $error = null;
        try {
            Marks::read($case->ok, Cases::secrets());
            $client = $dispatcher->open((object) $settings);
            $result = $this->call($case, $dispatcher, $client);
        } catch (Unsupported $e) {
            return ['unsupported' => $e->getMessage()];
        } catch (BadCase $e) {
            throw $e;
        } catch (\Throwable $e) {
            $error = $e;
        } finally {
            $client?->close();
        }
        $outcome = $error === null
            ? ['ok' => Result::of($result)]
            : ['fail' => Result::failure($error, opening: $client === null)];

        return $outcome + ['texts' => $case->hides ? [
            ...$this->logged,
            ...Result::shown([$client, $dispatcher->given(), $result]),
            ...($error === null ? [] : Result::trace($error)),
        ] : []];
    }

    /** Returns a body without each field that is null. */
    private static function withoutNull(mixed $value): mixed
    {
        if (\is_array($value)) {
            return array_map(self::withoutNull(...), $value);
        }
        if (!$value instanceof \stdClass) {
            return $value;
        }
        $fields = array_filter((array) $value, static fn(mixed $field): bool => $field !== null);

        return (object) array_map(self::withoutNull(...), $fields);
    }

    /** Makes the call of a case as often as it says, and returns the last result. */
    private function call(WireCase $case, Dispatcher $dispatcher, Permit $client): mixed
    {
        $client = $dispatcher->derive($client, $case->derive);
        $of = [$client, $case->do, $case->args];
        $call = static fn(): mixed => $case->iterates
            ? $dispatcher->iterate(...$of, take: $case->take, wait: $case->wait)
            : $dispatcher->dispatch(...$of, wait: $case->wait);
        for ($left = $case->repeat; $left > 1; --$left) {
            try {
                $call();
            } catch (PermitException) {
                // A case says only what the last call gives.
            }
        }

        return $call();
    }
}
