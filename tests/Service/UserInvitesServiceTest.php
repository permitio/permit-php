<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Exception\NotFoundException;
use Permit\Filter\UserInviteFilter;
use Permit\Model\UserInviteApprove;
use Permit\Model\UserInviteCreate;
use Permit\Model\UserInviteRead;
use Permit\Model\UserInviteStatus;
use Permit\Model\UserInviteUpdate;
use Permit\NotSet;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class UserInvitesServiceTest extends ServiceTestCase
{
    private const string INVITES = '/v2/facts/p/e/user_invites';
    private const string COMMON = '"organization_id":"o","project_id":"p",'
        . '"environment_id":"e","created_at":"2026-01-02T03:04:05Z",'
        . '"updated_at":"2026-01-02T03:04:05Z"';
    private const string USER = '{"key":"ann","id":"1",' . self::COMMON . '}';

    #[Test]
    public function readsAPageOfTheInvites(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::invite('i1') . ',' . self::invite('i2') . '],"total_count":7,'
                . '"page_count":4}',
        ));

        $filter = new UserInviteFilter(role: 'editor', tenant: 'a b', search: 'ann');
        $page = $this->permit->userInvites()->list($filter, page: 2, perPage: 2);

        self::assertSame(['i1', 'i2'], self::ids($page));
        self::assertSame([2, 7, 4], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent(
            'GET',
            self::INVITES . '?role=editor&tenant=a%20b&search=ann&page=2&per_page=2',
        );
    }

    /** @return iterable<string, array{UserInviteFilter|null, string}> */
    public static function filters(): iterable
    {
        yield 'no filter' => [null, ''];
        yield 'nothing' => [new UserInviteFilter(), ''];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(?UserInviteFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '{"data":[]}'));

        self::assertCount(0, $this->permit->userInvites()->list($filter));
        $this->assertSent('GET', self::INVITES . "?{$query}page=1");
    }

    /** @return iterable<string, array{array<string, null>}> */
    public static function missingValues(): iterable
    {
        foreach (['role', 'tenant', 'search'] as $name) {
            yield $name => [[$name => null]];
        }
    }

    /** @param array<string, null> $values */
    #[Test]
    #[DataProvider('missingValues')]
    public function refusesNullInAFilter(array $values): void
    {
        try {
            // @phpstan-ignore argument.type (Null has to be refused, because it would list more.)
            $this->permit->userInvites()->list(new UserInviteFilter(...$values));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    /** @return iterable<string, array{UserInviteFilter|null, int, string}> */
    public static function refusedLists(): iterable
    {
        $blank = 'is blank. Give a value, or leave it out.';
        yield 'an empty role' => [new UserInviteFilter(role: ''), 1, "role {$blank}"];
        yield 'a blank tenant' => [new UserInviteFilter(tenant: ' '), 1, "tenant {$blank}"];
        yield 'an empty search' => [new UserInviteFilter(search: ''), 1, "search {$blank}"];
        yield 'page zero' => [null, 0, 'page is below 1.'];
    }

    #[Test]
    #[DataProvider('refusedLists')]
    public function refusesAListOfSomethingThatDoesNotExist(
        ?UserInviteFilter $filter,
        int $page,
        string $message,
    ): void {
        $invites = $this->permit->userInvites();
        foreach ([$invites->list(...), $invites->all(...)] as $call) {
            self::assertRefused($message, static fn(): mixed => $call($filter, $page));
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAllInvitesPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":[' . self::invite('i1') . ']}'),
            StubServer::reply(200, '{"data":[' . self::invite('i2') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        $invites = $this->permit->userInvites()->all(new UserInviteFilter(tenant: 'acme'));

        $this->assertNothingSent();
        self::assertSame(['i1', 'i2'], self::ids($invites));
        $target = self::INVITES . '?tenant=acme&page=%d&per_page=100';
        foreach ([1, 2, 3] as $page) {
            $this->assertRequest($page - 1, 'GET', \sprintf($target, $page));
        }
    }

    #[Test]
    public function readsAnInvite(): void
    {
        $this->server->then(StubServer::reply(200, self::invite('i|1')));

        $invite = $this->permit->userInvites()->get('i|1');

        self::assertSame('i|1', $invite->id);
        $this->assertSent('GET', self::INVITES . '/i%7C1');
    }

    #[Test]
    public function createsAnInvite(): void
    {
        $this->server->then(StubServer::reply(200, self::invite('i1')));

        $invite = $this->permit->userInvites()->create(new UserInviteCreate(
            'ann@example.com',
            'r',
            't',
            UserInviteStatus::Pending,
            key: 'ann',
        ));

        self::assertSame('i1', $invite->id);
        $this->assertSent(
            'POST',
            self::INVITES,
            '{"email":"ann@example.com","role_id":"r","tenant_id":"t","status":"pending",'
                . '"key":"ann","first_name":null,"last_name":null,"resource_instance_id":null}',
        );
    }

    #[Test]
    public function changesAnInvite(): void
    {
        $this->server->then(StubServer::reply(200, self::invite('i1')));

        $invite = $this->permit->userInvites()->update('i1', self::update(firstName: null));

        self::assertSame('i1', $invite->id);
        $this->assertSent(
            'PATCH',
            self::INVITES . '/i1',
            '{"email":"ann@example.com","role_id":"r","tenant_id":"t","status":"pending",'
                . '"key":"ann","first_name":null,"last_name":"Lee","resource_instance_id":null}',
        );
    }

    /** The API would clear the first name without a word. */
    #[Test]
    public function refusesAChangeThatDoesNotNameEachField(): void
    {
        self::assertRefused(
            'UserInviteUpdate needs firstName. Give a value, or null to clear it.',
            fn() => $this->permit->userInvites()->update('i1', self::update(NotSet::Value)),
        );
        $this->assertNothingSent();
    }

    #[Test]
    public function deletesAnInvite(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->userInvites()->delete('i1');

        $this->assertSent('DELETE', self::INVITES . '/i1');
    }

    #[Test]
    public function findsAnInviteDeletedByAnEarlierAttempt(): void
    {
        $gone = StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such invite"}');
        $this->server->then(StubServer::drop(), $gone, $gone);
        $invites = $this->client(retry: new RetryPolicy(3, 0.0))->userInvites();

        $invites->delete('i1');
        self::assertCount(2, $this->server->requests());

        $this->expectException(NotFoundException::class);
        $invites->delete('i1');
    }

    #[Test]
    public function returnsTheUserOfAnApprovedInvite(): void
    {
        $this->server->then(StubServer::reply(200, self::USER));

        $user = $this->permit->userInvites()->approve(
            'i 1',
            new UserInviteApprove('ann@example.com', 'ann', attributes: ['level' => 3]),
        );

        self::assertSame('ann', $user->key);
        $this->assertSent(
            'POST',
            self::INVITES . '/i%201/approve',
            '{"email":"ann@example.com","key":"ann","attributes":{"level":3}}',
        );
    }

    #[Test]
    public function changesNothingTwice(): void
    {
        $error = StubServer::reply(500, '{}');
        $this->server->then($error, $error, $error);
        $invites = $this->client(retry: new RetryPolicy(3, 0.0))->userInvites();
        $approval = new UserInviteApprove('ann@example.com', 'ann');
        $calls = [
            'create_user_invite' => static fn() => $invites->create(self::create()),
            'update_user_invite' => static fn() => $invites->update('i1', self::update()),
            'approve_user_invite' => static fn() => $invites->approve('i1', $approval),
        ];
        foreach ($calls as $operation => $call) {
            try {
                $call();
                self::fail("The error of {$operation} was not thrown.");
            } catch (ApiException $e) {
                self::assertSame($operation, $e->operation);
            }
        }
        self::assertCount(3, $this->server->requests());
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedIds(): iterable
    {
        yield 'a blank ID' => [' ', 'user_invite_id is blank.'];
        yield 'a slash' => [
            'a/b',
            'user_invite_id has a slash, which this client does not send.',
        ];
    }

    #[Test]
    #[DataProvider('refusedIds')]
    public function refusesAnIdThatIsNoPartOfAPath(string $id, string $message): void
    {
        $invites = $this->permit->userInvites();
        $approval = new UserInviteApprove('ann@example.com', 'ann');
        $calls = [
            'get_user_invite' => static fn() => $invites->get($id),
            'update_user_invite' => static fn() => $invites->update($id, self::update()),
            'delete_user_invite' => static fn() => $invites->delete($id),
            'approve_user_invite' => static fn() => $invites->approve($id, $approval),
        ];
        foreach ($calls as $operation => $call) {
            self::assertRefused("{$operation}: {$message}", $call);
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function showsTheTextOfARefusedApprovalOnlyInTheDetails(): void
    {
        $text = 'The invite is for bea@example.org, and not for ann@example.com';
        $refused = StubServer::reply(400, json_encode([
            'id' => 'request-1',
            'title' => $text,
            'error_code' => 'INVITE_REFUSED',
            'message' => $text,
            'additional_info' => ['email' => 'bea@example.org'],
        ], JSON_THROW_ON_ERROR));
        $this->server->then($refused, $refused);
        $invites = $this->permit->userInvites();
        $approval = new UserInviteApprove('ann@example.com', 'ann');
        // A dump would show the arguments of the test runner, which holds the text itself.
        $withArguments = (string) ini_set('zend.exception_ignore_args', '1');
        try {
            $invites->approve('i1', $approval);
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            $shown = array_intersect_key(
                Values::forms($e),
                ['var_dump' => 1, 'print_r' => 1, 'debug_zval_dump' => 1, 'text' => 1],
            );
        } finally {
            ini_set('zend.exception_ignore_args', $withArguments);
        }
        $shown['trace'] = Values::trace(static fn() => $invites->approve('i1', $approval));

        self::assertSame(
            'approve_user_invite: status 400 INVITE_REFUSED (request request-1). Check that the'
                . ' invite is not approved already, and that the email is that of the invite',
            $e->getMessage(),
        );
        self::assertSame($text, $e->detail);
        self::assertSame(['email' => 'bea@example.org'], $e->additionalInfo);
        self::assertCount(5, $shown);
        foreach ($shown as $form => $shownText) {
            self::assertStringContainsString('INVITE_REFUSED', $shownText, $form);
            self::assertDoesNotMatchRegularExpression('/(ann|bea)@/', $shownText, $form);
        }
    }

    #[Test]
    public function repeatsTheTextOfAnotherErrorOfAnApproval(): void
    {
        $this->server->then(StubServer::reply(404, '{"message":"No such invite"}'));

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('approve_user_invite: status 404: No such invite');

        $this->permit->userInvites()->approve(
            'i1',
            new UserInviteApprove('ann@example.com', 'ann'),
        );
    }

    #[Test]
    public function showsNoCredentialThatAnErrorRepeats(): void
    {
        $this->server->then(StubServer::reply(
            400,
            '{"message":"Bearer ' . Values::SECRET . ' sent it"}',
        ));

        try {
            $this->permit->userInvites()->create(self::create());
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('Bearer [REDACTED] sent it', $e->detail);
        }
    }

    /** @param \Closure(): mixed $call */
    private static function assertRefused(string $message, \Closure $call): void
    {
        try {
            $call();
            self::fail("The call was not refused with: {$message}");
        } catch (\InvalidArgumentException $e) {
            self::assertSame($message, $e->getMessage());
        }
    }

    /**
     * @param iterable<UserInviteRead> $invites
     * @return list<string>
     */
    private static function ids(iterable $invites): array
    {
        $ids = [];
        foreach ($invites as $invite) {
            $ids[] = $invite->id;
        }

        return $ids;
    }

    private static function create(): UserInviteCreate
    {
        return new UserInviteCreate('ann@example.com', 'r', 't', UserInviteStatus::Pending);
    }

    private static function update(string|NotSet|null $firstName = 'Ann'): UserInviteUpdate
    {
        return new UserInviteUpdate(
            'ann@example.com',
            'r',
            't',
            UserInviteStatus::Pending,
            firstName: $firstName,
            key: 'ann',
            lastName: 'Lee',
            resourceInstanceId: null,
        );
    }

    private static function invite(string $id): string
    {
        return "{\"id\":\"{$id}\",\"email\":\"ann@example.com\",\"status\":\"pending\","
            . '"role_id":"r","tenant_id":"t","key":null,"first_name":null,"last_name":null,'
            . '"resource_instance_id":null,' . self::COMMON . '}';
    }
}
