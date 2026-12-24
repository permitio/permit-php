<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

use Permit\ClientOptions;
use Permit\LogEvent;
use Permit\Paged;
use Permit\Permit;
use Permit\RetryPolicy;
use Permit\Scope;
use Permit\SyncPolicy;
use Permit\SyncWait;
use Permit\Tests\Support\Unsupported;

/**
 * Makes the calls of the wire cases, with the settings, names and values of
 * api-specs/conformance/README.md. A method is found by its name, and gets named arguments.
 */
final class Dispatcher
{
    /** @var array<string, mixed> */
    private array $given = [];

    /**
     * @param array<string, string> $secrets The texts that the mark `$secret` names
     * @param \Closure(LogEvent): void $logger The logger of a client with the setting `log`
     */
    public function __construct(
        private readonly array $secrets,
        private readonly \Closure $logger,
    ) {}

    /** Creates a client. The SDK gets only what the settings name. */
    public function open(\stdClass $settings): Permit
    {
        $arguments = $options = [];
        foreach ($this->read($settings) as $name => $value) {
            match ($name) {
                'api_key', 'api_url', 'pdp_url' => $arguments[Operation::phpName($name)] = $value,
                'timeout_ms', 'api_timeout_ms', 'pdp_timeout_ms'
                    => $options[Operation::phpName(substr($name, 0, -3))] = self::seconds($value),
                'retry' => $options['retry'] = self::retry($value),
                'scope' => $options['scope'] = new Scope(...self::scope($value)),
                'wait_for_sync' => $options['waitForSync'] = new SyncWait(...self::wait($value)),
                'context' => $options['context'] = (array) $value,
                'default_tenant', 'facts_via_pdp'
                    => $options[Operation::phpName($name)] = $value,
                'log' => $options['logger'] = $value === true ? $this->logger : null,
                default => throw new BadCase("There is no setting {$name}."),
            };
        }

        return self::create(Permit::class, [
            ...$arguments,
            'options' => self::create(ClientOptions::class, $options),
        ]);
    }

    /** Returns a copy of a client with another scope or timeout. */
    public function derive(Permit $client, \stdClass $changes): Permit
    {
        foreach ($this->read($changes) as $name => $value) {
            $client = match ($name) {
                'scope' => $client->withScope(...self::scope($value)),
                'timeout_ms' => $client->withTimeout(self::seconds($value)),
                default => throw new BadCase("A client has no copy with another {$name}."),
            };
        }

        return $client;
    }

    /**
     * Calls the method that `do` names, and returns its result.
     *
     * @param \stdClass|null $wait The setting `wait_for_sync` for a copy of the service
     * @throws Unsupported If the types of PHP do not let a caller write the call
     */
    public function dispatch(
        Permit $client,
        string $do,
        \stdClass $args,
        ?\stdClass $wait = null,
    ): mixed {
        $result = $this->call($client, $do, $args, $wait);

        // PHP has one type for a list and a map. This is the only method that returns a map.
        return $do === 'permit.getUserPermissions' ? (object) $result : $result;
    }

    /**
     * Calls the iterator of a list, and returns its items.
     *
     * @param int|null $take How many items to read, or null for all
     * @return list<mixed>
     * @throws Unsupported If the types of PHP do not let a caller write the call
     */
    public function iterate(
        Permit $client,
        string $do,
        \stdClass $args,
        ?int $take,
        ?\stdClass $wait = null,
    ): array {
        $all = $this->call($client, $do, $args, $wait, iterator: true);
        if (!$all instanceof Paged) {
            throw new BadCase("The iterator of {$do} does not return a Paged.");
        }
        $items = [];
        foreach ($take === 0 ? [] : $all as $item) {
            $items[] = $item;
            if (\count($items) === $take) {
                break;
            }
        }

        return $items;
    }

    /** @return array<string, mixed> What the last call gave to the SDK */
    public function given(): array
    {
        return $this->given;
    }

    private function call(
        Permit $client,
        string $do,
        \stdClass $args,
        ?\stdClass $wait,
        bool $iterator = false,
    ): mixed {
        $operation = Operations::get($do);
        $method = $operation->reflect($iterator)
            ?? throw new BadCase("The SDK has no method for {$do}.");
        $target = $operation->service === 'permit'
            ? $client
            : self::invoke($client, $operation->service);
        try {
            if ($wait !== null) {
                $target = self::invoke($target, 'waitForSync', self::wait($wait));
            }
            $args = Marks::read($args, $this->secrets);
            \assert($args instanceof \stdClass);
            $this->given = Arguments::of($method, $operation, $args);
            if ($do === 'permit.filterObjects') {
                $this->given['resourceOf'] = Arguments::resource(...);
            }

            return self::invoke($target, $method->name, $this->given);
        } catch (\TypeError $e) {
            throw self::isOfTheCaller($e) ? new Unsupported('typed', previous: $e) : $e;
        }
    }

    /**
     * Calls a method as an application does: this file has strict types, and reflection has not.
     *
     * @param array<string, mixed> $arguments
     */
    private static function invoke(mixed $target, string $method, array $arguments = []): mixed
    {
        $call = [$target, $method];

        return \is_callable($call)
            ? $call(...$arguments)
            : throw new BadCase(get_debug_type($target) . " has no method {$method}.");
    }

    /** Returns whether these tests, and not the SDK, gave a value of another type. */
    private static function isOfTheCaller(\TypeError $e): bool
    {
        return str_starts_with($e->getTrace()[0]['file'] ?? '', \dirname(__DIR__));
    }

    /** @return array<string, mixed> The settings of a case, with what the marks stand for */
    private function read(\stdClass $settings): array
    {
        $values = [];
        foreach ((array) $settings as $name => $value) {
            $values[(string) $name] = Marks::read($value, $this->secrets);
        }

        return $values;
    }

    /**
     * Creates an object with named arguments, so that a wrong name or type ends the test.
     *
     * @template T of object
     * @param class-string<T> $class
     * @param array<string, mixed> $arguments
     * @return T
     */
    private static function create(string $class, array $arguments): object
    {
        return new $class(...$arguments);
    }

    private static function seconds(mixed $milliseconds): float
    {
        return \is_int($milliseconds)
            ? $milliseconds / 1000
            : throw new BadCase('A time has no whole number of milliseconds.');
    }

    private static function retry(mixed $value): RetryPolicy
    {
        if ($value === false) {
            return RetryPolicy::none();
        }
        $retry = self::fields($value, ['attempts', 'backoff_ms']);

        return \is_int($retry['attempts'])
            ? new RetryPolicy($retry['attempts'] - 1, self::seconds($retry['backoff_ms']))
            : throw new BadCase('The attempts are no whole number.');
    }

    /** @return array{project: string, environment: string|null} */
    private static function scope(mixed $value): array
    {
        $scope = self::fields($value, ['project', 'environment']);
        $project = $scope['project'];
        $environment = $scope['environment'];

        return \is_string($project) && ($environment === null || \is_string($environment))
            ? ['project' => $project, 'environment' => $environment]
            : throw new BadCase('A scope has a value that is no text.');
    }

    /** @return array{seconds: float, policy: SyncPolicy|null} */
    private static function wait(mixed $value): array
    {
        $wait = self::fields($value, ['ms', 'policy']);

        return [
            'seconds' => self::seconds($wait['ms']),
            'policy' => \is_string($wait['policy']) ? SyncPolicy::from($wait['policy']) : null,
        ];
    }

    /**
     * Returns the fields of a setting, with null for one that it does not have.
     *
     * @param list<string> $names Every field that the setting can have
     * @return array<string, mixed>
     */
    private static function fields(mixed $value, array $names): array
    {
        $fields = $value instanceof \stdClass ? (array) $value : null;
        if ($fields === null || array_diff(array_keys($fields), $names) !== []) {
            throw new BadCase('A setting has other fields than ' . implode(', ', $names) . '.');
        }
        $found = [];
        foreach ($names as $name) {
            $found[$name] = $fields[$name] ?? null;
        }

        return $found;
    }
}
