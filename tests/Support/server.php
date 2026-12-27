<?php

declare(strict_types=1);

// The process behind StubServer. It takes one command in each line of its input and gives one
// answer in each line of its output. It ends when its input closes.

use Permit\Tests\Support\StubConnection;

require __DIR__ . '/StubConnection.php';

// A client can go away at any time, and PHP warns about each write to it.
set_error_handler(static fn(): bool => true);

$certificate = $argv[1] ?? '';
$context = stream_context_create($certificate === '' ? [] : [
    'ssl' => ['local_cert' => $certificate],
]);
$listener = stream_socket_server(
    ($certificate === '' ? 'tcp' : 'tls') . '://127.0.0.1:0',
    context: $context,
);
if ($listener === false) {
    exit(1);
}
echo stream_socket_get_name($listener, false), "\n";

$text = '{"message":"The stub has no step planned for this request."}';
$length = strlen($text);
$unplanned = [
    'send',
    base64_encode("HTTP/1.1 500 Stub\r\nContent-Length: {$length}\r\n\r\n{$text}"),
];
$accepted = 0;
$requests = [];
/** @var list<list<array{string, string|int|float}>> $plan */
$plan = [];
/** @var array<int, StubConnection> $connections */
$connections = [];

while (true) {
    $now = microtime(true);
    $wakes = $now + 60.0;
    $read = [STDIN, $listener];
    $write = [];
    foreach ($connections as $number => $connection) {
        if (!$connection->advance($now)) {
            fclose($connection->socket);
            unset($connections[$number]);
            continue;
        }
        $read[] = $connection->socket;
        if ($connection->out !== '') {
            $write[] = $connection->socket;
        } elseif ($connection->wakes > $now) {
            $wakes = min($wakes, $connection->wakes);
        }
    }
    $none = null;
    $micros = (int) ceil(($wakes - $now) * 1e6);
    stream_select($read, $write, $none, intdiv($micros, 1_000_000), $micros % 1_000_000);

    if (in_array(STDIN, $read, true)) {
        $line = fgets(STDIN);
        if ($line === false) {
            exit(0);
        }
        /** @var array{do: string, steps?: list<list<array{string, string|int|float}>>} $command */
        $command = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        array_push($plan, ...$command['steps'] ?? []);
        echo json_encode([
            'connections' => $accepted,
            'open' => count($connections),
            'requests' => $command['do'] === 'requests' ? $requests : [],
            'unused' => count($plan),
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
    }
    if (in_array($listener, $read, true)) {
        $socket = stream_socket_accept($listener, 5.0);
        ++$accepted;
        if ($socket !== false) {
            stream_set_blocking($socket, false);
            $connections[$accepted] = new StubConnection($socket, $accepted);
        }
    }
    foreach ($connections as $number => $connection) {
        $alive = true;
        if (in_array($connection->socket, $write, true)) {
            $alive = $connection->flush();
        }
        if ($alive && in_array($connection->socket, $read, true)) {
            $data = (string) fread($connection->socket, 65_536);
            $connection->in .= $data;
            // A client that wants TLS starts with another byte, and would wait for an answer.
            $alive = $data !== ''
                ? preg_match('/^[[:print:]]/', $connection->in) === 1
                : !feof($connection->socket);
        }
        if (!$alive) {
            fclose($connection->socket);
            unset($connections[$number]);
            continue;
        }
        $end = strpos($connection->in, "\r\n\r\n");
        if ($end === false || $connection->actions !== [] || $connection->out !== '') {
            continue;
        }
        $lines = explode("\r\n", substr($connection->in, 0, $end));
        [$method, $target] = [...explode(' ', array_shift($lines)), '', ''];
        $headers = array_map(static function (string $line): array {
            [$name, $value] = [...explode(':', $line, 2), ''];

            return [$name, trim($value, ' ')];
        }, $lines);
        $length = 0;
        foreach ($headers as [$name, $value]) {
            $length = strtolower($name) === 'content-length' ? (int) $value : $length;
        }
        if (strlen($connection->in) < $end + 4 + $length) {
            continue;
        }
        $requests[] = [
            'method' => $method,
            'target' => $target,
            'headers' => $headers,
            'body' => base64_encode(substr($connection->in, $end + 4, $length)),
            'connection' => $number,
        ];
        $connection->in = substr($connection->in, $end + 4 + $length);
        $connection->actions = array_shift($plan) ?? [$unplanned];
    }
}
