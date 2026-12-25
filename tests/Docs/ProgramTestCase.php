<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\TestCase;

/** A test that runs a documented program against the stub server, as the API and as the PDP. */
abstract class ProgramTestCase extends TestCase
{
    protected const string ROOT = __DIR__ . '/../..';

    /** @return list<string> The files that fit the pattern */
    final protected static function files(string $pattern): array
    {
        $files = glob($pattern);

        return $files === false ? [] : $files;
    }

    /**
     * Runs a program, and checks that it sent these requests and no others.
     *
     * @param list<string> $command The file of the program, and its arguments
     * @param list<Exchange> $exchanges
     * @param string|null $certificate A PEM file with a certificate and its key, for https:
     * @param array<string, string> $environment The variables that only this program needs
     * @return string What the program printed
     */
    final protected function play(
        array $command,
        array $exchanges,
        ?string $certificate = null,
        array $environment = [],
    ): string {
        $server = new StubServer($certificate);
        try {
            $server->then(...array_column($exchanges, 'reply'));
            $printed = Program::run($command, [
                'PERMIT_API_KEY' => Values::SECRET,
                'PERMIT_API_URL' => $server->url,
                'PERMIT_PDP_URL' => $server->url,
                ...$environment,
            ]);
            $requests = $server->requests();
        } finally {
            $server->stop();
        }
        self::assertSame(
            array_column($exchanges, 'request'),
            // The time at which the program runs is not known before.
            preg_replace('/=\d{10}(?=&|\z)/', '={time}', array_map(
                static fn(array $request): string => "{$request['method']} {$request['target']}",
                $requests,
            )),
        );
        foreach ($exchanges as $index => $exchange) {
            if ($exchange->body !== null) {
                self::assertSame($exchange->body, $requests[$index]['body'] ?? null);
            }
        }

        return $printed;
    }
}
