<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ForbiddenException;
use Permit\Exception\ServerException;
use Permit\Exception\UnauthorizedException;
use Permit\Filter\AccessRequestFilter;
use Permit\Model\AccessRequestCreateDetails;
use Permit\Model\AccessRequestListItem;
use Permit\Model\AccessRequestRead;
use Permit\Model\AccessRequestReview;
use Permit\Model\AccessRequestReviewDeny;
use Permit\Model\AccessRequestUserCreate;
use Permit\Model\RequestStatus;
use Permit\RetryPolicy;
use Permit\Service\AccessRequestsService;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class AccessRequestsServiceTest extends ServiceTestCase
{
    private const string REQUESTS = '/v2/facts/p/e/access_requests/c%20c/user/u%7Cu/tenant/t%20t';
    private const string REQUEST = '{"id":"%s","status":"pending","type":"access_request",'
        . '"access_request_details":{"tenant":"t","role":"editor","resource":"doc"},'
        . '"organization_id":"o","project_id":"p","environment_id":"e",'
        . '"created_at":"2026-01-02T03:04:05Z","updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheRequests(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::request('r1') . '],"total_count":6,"page_count":2}',
        ));
        $filter = new AccessRequestFilter(RequestStatus::Pending, 'editor', 'doc', 'a b');

        $page = $this->permit->accessRequests()->list('c c', 'u|u', 't t', $filter, 2, 5);

        self::assertSame(['r1'], self::ids($page));
        self::assertSame([2, 6, 2], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::REQUESTS . '?status=pending&role=editor&resource=doc'
            . '&resource_instance_id=a%20b&page=2&per_page=5');
    }

    #[Test]
    public function sendsAStatusThatThisVersionDoesNotKnow(): void
    {
        $this->server->then(StubServer::reply(200, '{"data":[]}'));

        $this->permit->accessRequests()
            ->list('c c', 'u|u', 't t', new AccessRequestFilter(status: 'expired'));

        $this->assertSent('GET', self::REQUESTS . '?status=expired&page=1');
    }

    /** @return iterable<string, array{array<string, mixed>, class-string<\Throwable>}> */
    public static function refusedFilters(): iterable
    {
        foreach (['status', 'role', 'resource', 'resourceInstance'] as $name) {
            yield "null as {$name}" => [[$name => null], \TypeError::class];
            yield "a list as {$name}" => [[$name => []], \TypeError::class];
        }
        foreach (['role', 'resource', 'resourceInstance'] as $name) {
            yield "nothing as {$name}" => [[$name => ''], \InvalidArgumentException::class];
            yield "spaces as {$name}" => [[$name => ' '], \InvalidArgumentException::class];
        }
    }

    /**
     * @param array<string, mixed> $values
     * @param class-string<\Throwable> $class
     */
    #[Test]
    #[DataProvider('refusedFilters')]
    public function refusesAFilterThatWouldListMore(array $values, string $class): void
    {
        $requests = $this->permit->accessRequests();
        // @phpstan-ignore argument.type (It has to be refused, because it would list more.)
        $filter = static fn(): AccessRequestFilter => new AccessRequestFilter(...$values);
        $calls = [
            static fn(): mixed => $requests->list('c', 'u', 't', $filter()),
            static fn(): mixed => $requests->all('c', 'u', 't', $filter()),
        ];
        foreach ($calls as $call) {
            self::assertInstanceOf($class, self::thrownBy($call));
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAllRequestsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":[' . self::request('r1') . ']}'),
            StubServer::reply(200, '{"data":[' . self::request('r2') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        $all = $this->permit->accessRequests()
            ->all('c c', 'u|u', 't t', new AccessRequestFilter(role: 'editor'), perPage: 500);

        $this->assertNothingSent();
        self::assertSame(['r1', 'r2'], self::ids($all));
        foreach ([1, 2, 3] as $page) {
            $this->assertRequest(
                $page - 1,
                'GET',
                self::REQUESTS . "?role=editor&page={$page}&per_page=100",
            );
        }
    }

    /**
     * @return iterable<string, array{
     *     \Closure(AccessRequestsService): AccessRequestRead, string, string, ?string,
     * }> The call, its method, the end of its path, and its body
     */
    public static function calls(): iterable
    {
        yield 'get' => [
            static fn(AccessRequestsService $s): AccessRequestRead
                => $s->get('c c', 'u|u', 't t', 'r r'),
            'GET',
            '/r%20r',
            null,
        ];
        yield 'create' => [
            static fn(AccessRequestsService $s): AccessRequestRead => $s->create(
                'c c',
                'u|u',
                't t',
                new AccessRequestUserCreate(new AccessRequestCreateDetails('t t', 'editor'), 'why'),
            ),
            'POST',
            '',
            '{"access_request_details":{"tenant":"t t","role":"editor"},"reason":"why"}',
        ];
        yield 'approve' => [
            static fn(AccessRequestsService $s): AccessRequestRead
                => $s->approve('c c', 'u|u', 't t', 'r r', new AccessRequestReview('ok')),
            'PUT',
            '/r%20r/approve',
            '{"reviewer_comment":"ok"}',
        ];
        yield 'deny' => [
            static fn(AccessRequestsService $s): AccessRequestRead
                => $s->deny('c c', 'u|u', 't t', 'r r', new AccessRequestReviewDeny()),
            'PUT',
            '/r%20r/deny',
            '{}',
        ];
        yield 'cancel' => [
            static fn(AccessRequestsService $s): AccessRequestRead
                => $s->cancel('c c', 'u|u', 't t', 'r r'),
            'PUT',
            '/r%20r/cancel',
            null,
        ];
        yield 'updateReviewer' => [
            static fn(AccessRequestsService $s): AccessRequestRead
                => $s->updateReviewer('c c', 'u|u', 't t', 'r r', new AccessRequestReview('?')),
            'PATCH',
            '/r%20r/reviewer',
            '{"reviewer_comment":"?"}',
        ];
    }

    /** @param \Closure(AccessRequestsService): AccessRequestRead $call */
    #[Test]
    #[DataProvider('calls')]
    public function sendsACall(\Closure $call, string $method, string $path, ?string $json): void
    {
        $this->server->then(StubServer::reply(200, self::request('r1')));

        $request = $call($this->permit->accessRequests());

        self::assertSame('r1', $request->id);
        $this->assertSent($method, self::REQUESTS . $path, $json);
        self::assertSame('Bearer ' . Values::SECRET, $this->header(0, 'Authorization'));
    }

    /** The API refuses a second request, because the access request is not pending then. */
    #[Test]
    public function changesARequestOnceIfTheServerFails(): void
    {
        $requests = $this->client(retry: new RetryPolicy(3, 0.0))->accessRequests();
        $sent = 0;
        foreach (self::calls() as $name => [$call]) {
            if ($name === 'get') {
                continue;
            }
            $this->server->then(StubServer::reply(503, '{}'));

            self::assertInstanceOf(
                ServerException::class,
                self::thrownBy(static fn(): mixed => $call($requests)),
                $name,
            );
            self::assertCount(++$sent, $this->server->requests(), $name);
        }
    }

    #[Test]
    public function refusesToApproveWithAnotherRole(): void
    {
        $review = new AccessRequestReview('ok', role: 'viewer');
        $requests = $this->permit->accessRequests();

        $refusal = self::thrownBy(
            static fn(): mixed => $requests->approve('c', 'u', 't', 'r', $review),
        );

        self::assertInstanceOf(\InvalidArgumentException::class, $refusal);
        self::assertSame(
            'review has a role, and approving gives the role of the request. Change that first '
                . 'with updateAccessRequestReviewer() of elements.',
            $refusal->getMessage(),
        );
        $this->assertNothingSent();
    }

    #[Test]
    public function refusesAKeyThatIsNoPartOfAPath(): void
    {
        $requests = $this->permit->accessRequests();
        $parameters = ['elements_config_id', 'user_id', 'tenant_id', 'access_request_id'];
        foreach ($parameters as $index => $name) {
            $keys = ['c', 'u', 't', 'r'];
            $keys[$index] = 'a/b';
            $calls = [
                'get' => static fn(): mixed => $requests->get(...$keys),
                'cancel' => static fn(): mixed => $requests->cancel(...$keys),
                'approve' => static fn(): mixed
                    => $requests->approve(...[...$keys, new AccessRequestReview()]),
                'deny' => static fn(): mixed
                    => $requests->deny(...[...$keys, new AccessRequestReviewDeny()]),
            ];
            foreach ($calls as $method => $call) {
                $refusal = self::thrownBy($call);

                self::assertInstanceOf(\InvalidArgumentException::class, $refusal, $method);
                self::assertSame(
                    "{$method}_access_request: {$name} has a slash, which this client does not "
                        . 'send.',
                    $refusal->getMessage(),
                );
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function saysThatTheUserMayNotDoIt(): void
    {
        $this->server->then(
            StubServer::reply(401, '{"error_code":"UNAUTHORIZED","message":"No such user"}'),
            StubServer::reply(403, '{"error_code":"FORBIDDEN","message":"It is not pending"}'),
        );
        $requests = $this->permit->accessRequests();

        self::assertInstanceOf(
            UnauthorizedException::class,
            self::thrownBy(static fn(): mixed => $requests->cancel('c', 'nobody', 't', 'r')),
        );
        self::assertInstanceOf(
            ForbiddenException::class,
            self::thrownBy(static fn(): mixed => $requests->cancel('c', 'u', 't', 'r')),
        );
    }

    /** @param \Closure(): mixed $call */
    private static function thrownBy(\Closure $call): ?\Throwable
    {
        try {
            $call();
        } catch (\Throwable $e) {
            return $e;
        }

        return null;
    }

    /**
     * @param iterable<AccessRequestListItem> $requests
     * @return list<string>
     */
    private static function ids(iterable $requests): array
    {
        $ids = [];
        foreach ($requests as $request) {
            $ids[] = $request->id;
        }

        return $ids;
    }

    private static function request(string $id): string
    {
        return \sprintf(self::REQUEST, $id);
    }
}
