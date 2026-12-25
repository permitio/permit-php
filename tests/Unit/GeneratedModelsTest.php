<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Internal\Json\Decode;
use Permit\Internal\Json\InvalidReply;
use Permit\Internal\Json\Write;
use Permit\Model;
use Permit\Model\AttributeType;
use Permit\Model\JwksConfig;
use Permit\Model\ProxyConfigCreate;
use Permit\Model\ProxyConfigRead;
use Permit\Model\ResourceRead;
use Permit\Model\ResourceUpdate;
use Permit\Model\RoleDerivationSettings;
use Permit\Model\RoleRead;
use Permit\Model\UserCreate;
use Permit\Model\UserInviteCreate;
use Permit\Model\UserInviteStatus;
use Permit\Model\UserInviteUpdate;
use Permit\Model\UserRead;
use Permit\Model\UserRoleCreate;
use Permit\Model\UserUpdate;
use Permit\Model\WebhookUpdate;
use Permit\NotSet;
use Permit\ProxyConfigSecret;
use Permit\Secret;
use Permit\Tests\Generated\RequestModels;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** One known model for each rule of api-specs/emitter.py, and what is true for all models. */
final class GeneratedModelsTest extends TestCase
{
    private const string TIMES = '"created_at":"2026-01-02T03:04:05.678901+00:00",'
        . '"updated_at":"2026-01-02T05:04:05+02:00"';
    private const string IDS = '"environment_id":"e","id":"i","organization_id":"o","project_id":"p"';

    /** @return iterable<string, array{Model, string}> */
    public static function requests(): iterable
    {
        yield 'a field that is not set' => [new UserUpdate(), '{}'];
        yield 'null clears a field' => [
            new UserUpdate(attributes: null, email: null),
            '{"attributes":null,"email":null}',
        ];
        yield 'a map is an object, also if it is empty' => [
            new UserUpdate(attributes: []),
            '{"attributes":{}}',
        ];
        yield 'null is left out in a create' => [
            new UserCreate('ann', email: null, firstName: null, lastName: null),
            '{"key":"ann"}',
        ];
        yield 'null means that it has none' => [
            new UserInviteCreate('a@example.com', 'r', 't', UserInviteStatus::Pending),
            '{"email":"a@example.com","first_name":null,"key":null,"last_name":null,'
                . '"resource_instance_id":null,"role_id":"r","status":"pending","tenant_id":"t"}',
        ];
        yield 'the object of an invite' => [
            new UserInviteCreate('a@example.com', 'r', 't', 'pending', resourceInstanceId: 'i'),
            '{"email":"a@example.com","first_name":null,"key":null,"last_name":null,'
                . '"resource_instance_id":"i","role_id":"r","status":"pending","tenant_id":"t"}',
        ];
        yield 'the caller decides to clear' => [
            new UserInviteUpdate('a@example.com', 'r', 't', 'later', 'Ann', null, null, null),
            '{"email":"a@example.com","first_name":"Ann","key":null,"last_name":null,'
                . '"resource_instance_id":null,"role_id":"r","status":"later","tenant_id":"t"}',
        ];
        yield 'a default that a reply means' => [
            new RoleDerivationSettings(),
            '{"no_direct_roles_on_object":false}',
        ];
        yield 'credentials' => [
            new WebhookUpdate('https://example.com', new Secret('s')),
            '{"bearer_token":"s","url":"https://example.com"}',
        ];
        yield 'a credential of a proxy' => [
            new ProxyConfigCreate('k', 'n', secret: ProxyConfigSecret::headers(['X-Key' => 's'])),
            '{"key":"k","name":"n","secret":{"X-Key":"s"}}',
        ];
        yield 'one text or several' => [
            new JwksConfig(audience: ['a'], issuer: null),
            '{"audience":["a"],"issuer":null}',
        ];
    }

    #[Test]
    #[DataProvider('requests')]
    public function sendsWhatTheCallerSets(Model $model, string $json): void
    {
        self::assertSame($json, Write::encode($model, 'body'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function refusedNulls(): iterable
    {
        yield 'an update that does not clear it' => ['ResourceUpdate', '{"name":null}', 'name'];
        yield 'the object of a role' => [
            'UserRoleCreate',
            '{"role":"editor","resource_instance":null}',
            'resourceInstance',
        ];
        yield 'the tenant of a role' => [
            'RoleAssignmentCreate',
            '{"role":"editor","user":"ann","tenant":null}',
            'tenant',
        ];
        yield 'the object of an invite' => [
            'UserInviteCreate',
            '{"email":"a@example.com","role_id":"r","tenant_id":"t","status":"pending",'
                . '"resource_instance_id":null}',
            'resourceInstanceId',
        ];
        yield 'the access of an API key' => [
            'ApiKeyCreate',
            '{"organization_id":"o","access_level":null}',
            'accessLevel',
        ];
    }

    #[Test]
    #[DataProvider('refusedNulls')]
    public function refusesNullWhereItSaysNothing(string $model, string $json, string $name): void
    {
        $this->expectException(\TypeError::class);
        $this->expectExceptionMessage("(\${$name}) must be of type");

        RequestModels::read($model, Decode::body($json), 'body');
    }

    /** @return iterable<string, array{Model, string}> */
    public static function blankKeys(): iterable
    {
        yield 'the tenant of a role' => [new UserRoleCreate('editor', tenant: ' '), 'tenant'];
        yield 'the object of a role' => [
            new UserRoleCreate('editor', resourceInstance: ''),
            'resourceInstance',
        ];
        yield 'the role of a new user' => [
            new UserCreate('ann', roleAssignments: [new UserRoleCreate('editor', tenant: '')]),
            'tenant',
        ];
        yield 'the object of an invite' => [
            new UserInviteCreate('a@example.com', 'r', 't', 'pending', resourceInstanceId: ''),
            'resourceInstanceId',
        ];
        yield 'the object of an invite that changes' => [
            new UserInviteUpdate('a@example.com', 'r', 't', 'pending', null, null, null, ' '),
            'resourceInstanceId',
        ];
    }

    #[Test]
    #[DataProvider('blankKeys')]
    public function refusesABlankKeyThatSaysWhereARoleApplies(Model $model, string $name): void
    {
        self::assertStringNotContainsString('a@example.com', (string) $model);

        $this->expectExceptionObject(new \InvalidArgumentException(
            "{$name} is blank. Give its key or ID.",
        ));

        Write::encode($model, 'body');
    }

    #[Test]
    public function asksForADecisionWhereTheApiNeedsOne(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'UserInviteUpdate needs key. Give a value, or null to clear it.',
        ));

        new UserInviteUpdate('a@example.com', 'r', 't', 'pending', firstName: null);
    }

    #[Test]
    public function namesTheFieldThatHoldsAListInPlaceOfAMap(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'typeAttributes is a list. Give each value a name.',
        ));

        Write::encode(new ResourceUpdate(typeAttributes: ['a']), 'body');
    }

    #[Test]
    public function readsAReply(): void
    {
        $user = UserRead::read(Decode::body(
            '{"key":"ann","email":"a@example.com","attributes":{"7":{}},"new":1,'
                . '"roles":[{"role":"admin","tenant":"t"}],' . self::TIMES . ',' . self::IDS . '}',
        ), 'reply');

        self::assertSame('ann', $user->key);
        self::assertSame('2026-01-02 03:04:05.678901', $user->createdAt->format('Y-m-d H:i:s.u'));
        self::assertTrue($user->updatedAt < $user->createdAt);
        self::assertSame('admin', $user->roles[0]->role);
        self::assertEquals([7 => new \stdClass()], $user->attributes);
        self::assertNull($user->firstName);
        self::assertSame([], $user->associatedTenants);
        self::assertSame(
            '{"associated_tenants":[],"attributes":{"7":{}},'
                . '"created_at":"2026-01-02T03:04:05.678901+00:00","email":"a@example.com",'
                . '"environment_id":"e","first_name":null,"id":"i","key":"ann","last_name":null,'
                . '"organization_id":"o","project_id":"p","roles":[{"role":"admin","tenant":"t"}],'
                . '"updated_at":"2026-01-02T05:04:05.000000+02:00"}',
            json_encode($user, JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function namesTheFieldThatAReplyMisses(): void
    {
        $this->expectExceptionObject(new InvalidReply('reply.key is missing'));

        UserRead::read(Decode::body('{' . self::TIMES . ',' . self::IDS . '}'), 'reply');
    }

    #[Test]
    public function readsAMissingModelAsNull(): void
    {
        $role = RoleRead::read(Decode::body(
            '{"key":"k","name":"n",' . self::TIMES . ',' . self::IDS . '}',
        ), 'reply');

        self::assertNull($role->grantedTo);
    }

    #[Test]
    public function readsMapsOfModelsAndKeepsAnUnknownValueOfAnEnum(): void
    {
        $resource = ResourceRead::read(Decode::body(
            '{"key":"doc","name":"Doc","action_groups":{"0":["read"],"1":[]},'
                . '"attributes":{"size":{"id":"1","type":"number"},"at":{"id":"2","type":"new"}},'
                . self::TIMES . ',' . self::IDS . '}',
        ), 'reply');

        self::assertSame(['size', 'at'], array_keys($resource->attributes ?? []));
        self::assertSame(['number', 'new'], array_column($resource->attributes ?? [], 'type'));
        self::assertNull(AttributeType::tryFrom('new'));
        self::assertSame([['read'], []], $resource->actionGroups);
        self::assertStringContainsString(
            '"action_groups":{"0":["read"],"1":[]}',
            json_encode($resource, JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function readsAMissingFieldOfAModelOfBothDirectionsAsNotSet(): void
    {
        $jwks = JwksConfig::read(Decode::body('{"issuer":"me","ttl":null}'), 'reply');

        self::assertSame(['me'], $jwks->issuer);
        self::assertSame(NotSet::Value, $jwks->ttl);
        self::assertSame(NotSet::Value, $jwks->audience);
        self::assertSame('{"issuer":["me"]}', Write::encode($jwks, 'body'));
        self::assertFalse(RoleDerivationSettings::read(
            new \stdClass(),
            'reply',
        )->noDirectRolesOnObject);
    }

    #[Test]
    public function showsNoCredentialOfAReply(): void
    {
        $config = ProxyConfigRead::read(Decode::body(
            '{"key":"k","name":"n","secret":"' . Values::SECRET . '",'
                . self::TIMES . ',' . self::IDS . '}',
        ), 'reply');

        self::assertSame(Values::SECRET, $config->secret?->secrets()[0]);
        foreach (Values::forms($config) as $form => $text) {
            self::assertStringNotContainsString(Values::SECRET, $text, $form);
        }
    }

    #[Test]
    public function showsNoCredentialOfABrokenReplyInATrace(): void
    {
        $reply = Decode::body('{"key":7,"secret":"' . Values::SECRET . '"}');

        $trace = Values::trace(static fn(): mixed => ProxyConfigRead::read($reply, 'reply'));

        self::assertStringContainsString('reply.', $trace);
        self::assertStringNotContainsString(Values::SECRET, $trace);
    }

    #[Test]
    public function buildsTheRequestModelsOfTheWireCases(): void
    {
        $json = '{"attributes":{"a":[1.0]},"email":null}';
        $user = RequestModels::read('UserUpdate', Decode::body($json), 'body');

        self::assertSame($json, Write::encode($user, 'body'));
        self::assertTrue($user->equals(new UserUpdate(attributes: ['a' => [1.0]], email: null)));
        self::assertTrue(
            RequestModels::read('RoleDerivationSettings', new \stdClass(), 'body')
                ->equals(new RoleDerivationSettings()),
        );
    }

    #[Test]
    public function buildsAModelWithANullThatIsLeftOut(): void
    {
        $user = RequestModels::read(
            'UserCreate',
            Decode::body('{"key":"ann","email":null}'),
            'body',
        );

        self::assertTrue($user->equals(new UserCreate('ann', email: null)));
        self::assertSame('{"key":"ann"}', Write::encode($user, 'body'));
    }

    /** @return iterable<string, array{\ReflectionClass<Model>}> */
    public static function classes(): iterable
    {
        foreach (self::files() as $name => $class) {
            if (is_subclass_of($class, Model::class)) {
                yield $name => [new \ReflectionClass($class)];
            }
        }
    }

    #[Test]
    public function everyFileHoldsAModelOrAnEnum(): void
    {
        $files = self::files();

        self::assertGreaterThan(100, \count($files));
        foreach ($files as $name => $class) {
            self::assertTrue(
                is_subclass_of($class, Model::class) || is_subclass_of($class, \BackedEnum::class),
                $name,
            );
        }
    }

    /** @param \ReflectionClass<Model> $class */
    #[Test]
    #[DataProvider('classes')]
    public function hidesTheSameValuesInADumpAndInATrace(\ReflectionClass $class): void
    {
        $inATrace = [];
        foreach (self::parameters($class) as $parameter) {
            $type = (string) $parameter->getType();
            if ($parameter->getAttributes(\SensitiveParameter::class) !== []) {
                $inATrace[] = $parameter->getName();
            } else {
                self::assertStringNotContainsString('Secret', $type, $parameter->getName());
            }
        }
        sort($inATrace);

        self::assertSame($class->getConstant('HIDDEN'), $inATrace);
    }

    /** @param \ReflectionClass<Model> $class */
    #[Test]
    #[DataProvider('classes')]
    public function saysWhatNullDoes(\ReflectionClass $class): void
    {
        $constructor = $class->getMethod('__construct');
        $doc = preg_replace('/\s*\n\s*\*\s*/', ' ', (string) $constructor->getDocComment());
        if (str_contains((string) $doc, '@internal')) {
            self::assertTrue($class->hasMethod('read'));

            return;
        }

        self::assertLessThanOrEqual(5, $constructor->getNumberOfRequiredParameters());
        foreach (self::parameters($class) as $parameter) {
            $name = $parameter->getName();
            preg_match("/ \\\${$name}\\b(.*?)(?= @(param|throws)|\\*\\/|$)/", (string) $doc, $text);
            $says = preg_match(
                '/Null clears it\.|null to clear|Null means that it has none\.|Null is left out\./',
                $text[1] ?? '',
            );
            self::assertSame($parameter->allowsNull(), $says === 1, $name);
        }
    }

    /**
     * @param \ReflectionClass<Model> $class
     * @return list<\ReflectionParameter>
     */
    private static function parameters(\ReflectionClass $class): array
    {
        return $class->getMethod('__construct')->getParameters();
    }

    /** @return array<string, class-string> */
    private static function files(): array
    {
        $files = [];
        $paths = glob(__DIR__ . '/../../src/Model/*.php');
        foreach ($paths === false ? [] : $paths as $file) {
            $name = basename($file, '.php');
            $class = "Permit\\Model\\{$name}";
            if (!class_exists($class)) {
                throw new \LogicException("{$file} does not hold {$class}.");
            }
            $files[$name] = $class;
        }

        return $files;
    }
}
