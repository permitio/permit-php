<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

/** A PHP program that runs in a process of its own, as an application does. */
final class Program
{
    private const float LIMIT = 20.0;

    /**
     * Returns what the program printed.
     *
     * @param list<string> $command The file of the program, and its arguments
     * @param array<string, string> $environment All variables that it has
     * @throws \RuntimeException If it takes too long, writes an error or ends with one
     */
    public static function run(array $command, array $environment): string
    {
        $output = tmpfile();
        $errors = tmpfile();
        if ($output === false || $errors === false) {
            throw new \RuntimeException('There is no file for the output of the program.');
        }
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', ...$command],
            [0 => ['file', '/dev/null', 'r'], 1 => $output, 2 => $errors],
            $pipes,
            env_vars: $environment,
        );
        if ($process === false) {
            throw new \RuntimeException("{$command[0]} did not start.");
        }
        $end = hrtime(true) + self::LIMIT * 1e9;
        do {
            usleep(5_000);
            $status = proc_get_status($process);
        } while ($status['running'] && hrtime(true) < $end);
        if ($status['running']) {
            proc_terminate($process, SIGKILL);
        }
        proc_close($process);
        $printed = self::text($output);
        $wrong = self::text($errors);

        if ($status['running'] || $status['exitcode'] !== 0 || $wrong !== '') {
            $why = $status['running'] ? 'took too long' : "ended with {$status['exitcode']}";
            throw new \RuntimeException("{$command[0]} {$why}:\n{$printed}\n{$wrong}");
        }

        return $printed;
    }

    /**
     * Reads the file from its start, wherever the program left the position that both share.
     *
     * @param resource $file
     */
    private static function text(mixed $file): string
    {
        return (string) file_get_contents(stream_get_meta_data($file)['uri'] ?? '');
    }
}
