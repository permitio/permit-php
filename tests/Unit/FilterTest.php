<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Filter\AuditLogFilter;
use Permit\Filter\GroupFilter;
use Permit\Filter\ResourceActionFilter;
use Permit\Filter\ResourceActionGroupFilter;
use Permit\Filter\ResourceFilter;
use Permit\Filter\RoleFilter;
use Permit\Filter\TenantFilter;
use Permit\Filter\TenantUserFilter;
use Permit\Filter\UserFilter;
use Permit\Filter\UserInviteFilter;
use Permit\Permit;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FilterTest extends TestCase
{
    private const string EMAIL = 'ann@example.com';

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function filters(): iterable
    {
        $attributes = ['owner' => self::EMAIL];
        yield 'tenants' => [
            new TenantFilter('gold', $attributes),
            ['search' => 'gold', 'attributes' => '[REDACTED]'],
        ];
        yield 'roles' => [new RoleFilter(attributes: $attributes), ['attributes' => '[REDACTED]']];
        yield 'resources' => [
            new ResourceFilter(attributes: $attributes),
            ['includeBuiltIn' => false, 'attributes' => '[REDACTED]'],
        ];
        yield 'actions' => [
            new ResourceActionFilter($attributes),
            ['attributes' => '[REDACTED]'],
        ];
        yield 'action groups' => [
            new ResourceActionGroupFilter($attributes),
            ['attributes' => '[REDACTED]'],
        ];
        yield 'users' => [
            new UserFilter(self::EMAIL, role: 'admin'),
            ['search' => '[REDACTED]', 'role' => 'admin', 'includeResourceInstanceRoles' => false],
        ];
        yield 'users of a tenant' => [
            new TenantUserFilter(self::EMAIL),
            ['search' => '[REDACTED]', 'includeResourceInstanceRoles' => false],
        ];
        yield 'invites' => [
            new UserInviteFilter(tenant: 'acme', search: self::EMAIL),
            ['tenant' => 'acme', 'search' => '[REDACTED]'],
        ];
        yield 'groups' => [
            new GroupFilter(resource: 'team', search: self::EMAIL),
            ['resource' => 'team', 'search' => '[REDACTED]'],
        ];
        yield 'audit logs' => [
            new AuditLogFilter(users: [self::EMAIL], decision: false),
            ['users' => '[REDACTED]', 'decision' => false],
        ];
    }

    /** @param array<string, mixed> $shown */
    #[Test]
    #[DataProvider('filters')]
    public function showsNoPersonalDataInADump(object $filter, array $shown): void
    {
        self::assertSame(print_r($shown, true), self::fields($filter));
        self::assertHidden($filter);
    }

    #[Test]
    public function showsNoPersonalDataInADumpOfAList(): void
    {
        $permit = new Permit(Values::SECRET);

        self::assertHidden($permit->users()->all(new UserFilter(self::EMAIL)));
        self::assertHidden($permit->tenants()->all(new TenantFilter(self::EMAIL)));
    }

    /** @return iterable<string, array{class-string, array<string, mixed>}> */
    public static function refused(): iterable
    {
        $search = ['search' => self::EMAIL];
        yield 'users' => [UserFilter::class, [...$search, 'role' => 5]];
        yield 'users of a tenant' => [TenantUserFilter::class, [...$search, 'role' => 5]];
        yield 'invites' => [UserInviteFilter::class, [...$search, 'role' => 5]];
        yield 'groups' => [GroupFilter::class, [...$search, 'tenant' => 5]];
        yield 'audit logs' => [AuditLogFilter::class, ['users' => [self::EMAIL], 'tenant' => 5]];
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $arguments
     */
    #[Test]
    #[DataProvider('refused')]
    public function showsNoPersonalDataInATrace(string $class, array $arguments): void
    {
        $text = Values::trace(static fn(): object => new $class(...$arguments));

        self::assertStringContainsString('must be of type', $text);
        self::assertStringNotContainsString(self::EMAIL, $text);
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function texts(): iterable
    {
        $files = glob(__DIR__ . '/../../src/Filter/*.php');
        foreach ($files === false ? [] : $files as $file) {
            $class = 'Permit\\Filter\\' . basename($file, '.php');
            \assert(class_exists($class));
            $constructor = new \ReflectionMethod($class, '__construct');
            foreach ($constructor->getParameters() as $parameter) {
                $name = $parameter->getName();
                if (\in_array('string', explode('|', (string) $parameter->getType()), true)) {
                    yield "{$class} {$name}" => [$class, $name];
                }
            }
        }
    }

    /** @param class-string $class */
    #[Test]
    #[DataProvider('texts')]
    public function refusesABlankText(string $class, string $name): void
    {
        $users = \in_array($class, [UserFilter::class, TenantUserFilter::class], true);
        foreach (['', " \u{A0}"] as $blank) {
            $message = null;
            try {
                $filter = new $class(...[$name => $blank]);
                \assert(method_exists($filter, 'query'));
                $filter->query();
            } catch (\InvalidArgumentException $e) {
                $message = $e->getMessage();
            }

            // This one lists the users without a role.
            $expected = $users && $name === 'role'
                ? null
                : "{$name} is blank. Give a value, or leave it out.";
            self::assertSame($expected, $message);
        }
    }

    private static function assertHidden(object $value): void
    {
        $forms = Values::forms($value);
        foreach (['var_dump', 'print_r', 'debug_zval_dump'] as $form) {
            self::assertDoesNotMatchRegularExpression('/ann(@|%40)example/', $forms[$form], $form);
        }
    }

    /** Returns what print_r() shows of an object, as if it were an array. */
    private static function fields(object $value): string
    {
        return str_replace($value::class . ' Object', 'Array', print_r($value, true));
    }
}
