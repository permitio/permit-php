<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\CheckUser;
use Permit\Exception\ServerException;
use Permit\Filter\ElementsAccessRequestFilter;
use Permit\Filter\OperationApprovalFilter;
use Permit\Model\AccessRequestCreateDetails;
use Permit\Model\AccessRequestRead;
use Permit\Model\AccessRequestReview;
use Permit\Model\AccessRequestReviewDeny;
use Permit\Model\AccessRequestUserCreate;
use Permit\Model\OperationApprovalCreateDetails;
use Permit\Model\OperationApprovalRead;
use Permit\Model\OperationApprovalReview;
use Permit\Model\OperationApprovalUserCreate;
use Permit\Model\RequestStatus;
use Permit\RetryPolicy;
use Permit\Secret;
use Permit\Service\ElementsService;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ElementsServiceTest extends ServiceTestCase
{
    private const string TOKEN = 'elements-token-CANARY-0123456789';
    private const string LOGIN = '/v2/auth/elements_login_as';
    private const string REQUESTS = '/v2/elements/p/e/config/c%20c/access_requests';
    private const string APPROVALS = '/v2/elements/p/e/config/c%20c/operation_approval';

    /** It has every field that an access request or an operation approval needs. */
    private const string ITEM = '{"id":"%s","status":"pending","requesting_user_id":"u",'
        . '"access_request_details":{"tenant":"t","role":"editor","resource":"doc",'
        . '"resource_instance":"1"},"organization_id":"o","project_id":"p","environment_id":"e",'
        . '"created_at":"2026-01-02T03:04:05Z","updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function logsAUserIn(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"redirect_url":"https://embed/login?token=CANARY-1","token":"CANARY-2",'
                . '"element_bearer_token":"CANARY-3","error":null,"error_code":null,"extra":null}',
        ));

        $login = $this->permit->elements()->loginAs('a b', 'acme');

        self::assertSame('https://embed/login?token=CANARY-1', $login->redirectUrl->reveal());
        self::assertSame('CANARY-2', $login->token?->reveal());
        self::assertSame('CANARY-3', $login->elementsToken?->reveal());
        foreach (Values::forms($login) as $form => $text) {
            self::assertStringNotContainsString('CANARY', $text, $form);
        }
        $this->assertSent('POST', self::LOGIN, '{"tenant_id":"acme","user_id":"a b"}');
        self::assertSame('Bearer ' . Values::SECRET, $this->header(0, 'Authorization'));
    }

    #[Test]
    public function returnsTheErrorOfARefusedLogin(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"redirect_url":"https://embed/error","error":"No such user","error_code":404,'
                . '"token":null,"element_bearer_token":null}',
        ));

        $login = $this->permit->elements()->loginAs('nobody', 'acme');

        self::assertSame('No such user', $login->error);
        self::assertSame(404, $login->errorCode);
        self::assertNull($login->elementsToken);
    }

    /** PHP makes this text of a user if the file of the caller has no strict types. */
    #[Test]
    public function refusesAModelInPlaceOfAKeyOfALogin(): void
    {
        $elements = $this->permit->elements();
        $model = (string) new CheckUser('ann');

        foreach (['user' => [$model, 'acme'], 'tenant' => ['ann', $model]] as $name => $keys) {
            $refusal = self::thrownBy(static fn(): mixed => $elements->loginAs(...$keys));

            self::assertInstanceOf(\InvalidArgumentException::class, $refusal);
            self::assertSame(
                "{$name} is the text form of a model. Pass the key that the model has.",
                $refusal->getMessage(),
            );
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAPageOfTheAccessRequests(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::item('r1') . '],"total_count":6,"page_count":2}',
        ));
        $filter = new ElementsAccessRequestFilter('approved', 't t', 'editor', 'doc', 'a b');

        $page = $this->permit->elements()->listAccessRequests('c c', self::TOKEN, $filter, 2, 5);

        self::assertSame('r1', $page->items[0]->id ?? null);
        self::assertSame([2, 6, 2], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::REQUESTS . '?status=approved&tenant=t%20t&role=editor'
            . '&resource=doc&resource_instance_id=a%20b&page=2&per_page=5');
        self::assertSame('Bearer ' . self::TOKEN, $this->header(0, 'Authorization'));
    }

    #[Test]
    public function readsAllAccessRequestsAsTheUser(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":[' . self::item('r1') . ']}'),
            StubServer::reply(200, '{"data":[' . self::item('r2') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        $all = $this->permit->elements()->allAccessRequests(
            'c c',
            self::TOKEN,
            new ElementsAccessRequestFilter(RequestStatus::Pending),
        );

        $this->assertNothingSent();
        $ids = [];
        foreach ($all as $request) {
            $ids[] = $request->id;
        }
        self::assertSame(['r1', 'r2'], $ids);
        foreach ([1, 2, 3] as $page) {
            $target = self::REQUESTS . "?status=pending&page={$page}&per_page=100";
            $this->assertRequest($page - 1, 'GET', $target);
            self::assertSame('Bearer ' . self::TOKEN, $this->header($page - 1, 'Authorization'));
        }
    }

    /** The API leaves out what the user can't review, so an empty page can come before the last. */
    #[Test]
    public function readsAnEmptyPageOfTheOperationApprovals(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":[],"total_count":2,"page_count":2}'),
            StubServer::reply(200, '{"data":[' . self::item('o1') . '],"total_count":2}'),
        );
        $elements = $this->permit->elements();
        $filter = new OperationApprovalFilter(RequestStatus::Pending, 'doc', 'a b');

        $first = $elements->listOperationApprovals('c c', self::TOKEN, $filter, perPage: 1);
        $second = $elements->listOperationApprovals('c c', self::TOKEN, $filter, 2, 1);

        self::assertSame([[], 2], [$first->items, $first->totalCount]);
        self::assertSame('o1', $second->items[0]->id ?? null);
        $target = self::APPROVALS . '?status=pending&resource=doc&resource_instance=a%20b';
        $this->assertRequest(0, 'GET', "{$target}&page=1&per_page=1");
        $this->assertRequest(1, 'GET', "{$target}&page=2&per_page=1");
        self::assertSame('Bearer ' . self::TOKEN, $this->header(0, 'Authorization'));
    }

    /** @return iterable<string, array{array<string, mixed>, class-string<\Throwable>}> */
    public static function refusedFilters(): iterable
    {
        foreach (['status', 'tenant', 'role', 'resource', 'resourceInstance'] as $name) {
            yield "null as {$name}" => [[$name => null], \TypeError::class];
            yield "a list as {$name}" => [[$name => []], \TypeError::class];
            if ($name !== 'status') {
                yield "nothing as {$name}" => [[$name => ''], \InvalidArgumentException::class];
                yield "spaces as {$name}" => [[$name => ' '], \InvalidArgumentException::class];
            }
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
        $elements = $this->permit->elements();
        // @phpstan-ignore argument.type (It has to be refused, because it would list more.)
        $filter = static fn(): mixed => new ElementsAccessRequestFilter(...$values);
        $calls = [
            static fn(): mixed => $elements->listAccessRequests('c', self::TOKEN, $filter()),
            static fn(): mixed => $elements->allAccessRequests('c', self::TOKEN, $filter()),
        ];
        if (array_intersect_key($values, ['tenant' => 1, 'role' => 1]) === []) {
            // @phpstan-ignore argument.type (It has to be refused, because it would list more.)
            $filter = static fn(): mixed => new OperationApprovalFilter(...$values);
            $calls[] = static fn(): mixed
                => $elements->listOperationApprovals('c', self::TOKEN, $filter());
        }
        foreach ($calls as $call) {
            self::assertInstanceOf($class, self::thrownBy($call));
        }
        $this->assertNothingSent();
    }

    /**
     * @return iterable<string, array{
     *     \Closure(ElementsService, Secret): (AccessRequestRead|OperationApprovalRead),
     *     string, string, ?string,
     * }> The call with a token, its method, its path, and its body
     */
    public static function calls(): iterable
    {
        $requests = self::REQUESTS;
        $approvals = self::APPROVALS;
        yield 'getAccessRequest' => [
            static fn(ElementsService $s, Secret $token): AccessRequestRead
                => $s->getAccessRequest('c c', $token->reveal(), 'r r'),
            'GET',
            "{$requests}/r%20r",
            null,
        ];
        yield 'createAccessRequest' => [
            static fn(ElementsService $s, Secret $token): AccessRequestRead
                => $s->createAccessRequest(
                    'c c',
                    $token->reveal(),
                    new AccessRequestUserCreate(new AccessRequestCreateDetails('t', 'editor')),
                ),
            'POST',
            $requests,
            '{"access_request_details":{"tenant":"t","role":"editor"}}',
        ];
        yield 'approveAccessRequest' => [
            static fn(ElementsService $s, Secret $token): AccessRequestRead
                => $s->approveAccessRequest(
                    'c c',
                    $token->reveal(),
                    'r r',
                    new AccessRequestReview('ok'),
                ),
            'PUT',
            "{$requests}/r%20r/approve",
            '{"reviewer_comment":"ok"}',
        ];
        yield 'denyAccessRequest' => [
            static fn(ElementsService $s, Secret $token): AccessRequestRead
                => $s->denyAccessRequest(
                    'c c',
                    $token->reveal(),
                    'r r',
                    new AccessRequestReviewDeny('no'),
                ),
            'PUT',
            "{$requests}/r%20r/deny",
            '{"reviewer_comment":"no"}',
        ];
        yield 'cancelAccessRequest' => [
            static fn(ElementsService $s, Secret $token): AccessRequestRead
                => $s->cancelAccessRequest('c c', $token->reveal(), 'r r'),
            'PUT',
            "{$requests}/r%20r/cancel",
            null,
        ];
        yield 'updateAccessRequestReviewer' => [
            static fn(ElementsService $s, Secret $token): AccessRequestRead
                => $s->updateAccessRequestReviewer(
                    'c c',
                    $token->reveal(),
                    'r r',
                    new AccessRequestReview(role: 'viewer'),
                ),
            'PATCH',
            "{$requests}/r%20r/reviewer",
            '{"role":"viewer"}',
        ];
        yield 'getOperationApproval' => [
            static fn(ElementsService $s, Secret $token): OperationApprovalRead
                => $s->getOperationApproval('c c', $token->reveal(), 'o o'),
            'GET',
            "{$approvals}/o%20o",
            null,
        ];
        yield 'createOperationApproval' => [
            static fn(ElementsService $s, Secret $token): OperationApprovalRead
                => $s->createOperationApproval(
                    'c c',
                    $token->reveal(),
                    new OperationApprovalUserCreate(
                        new OperationApprovalCreateDetails('t', 'doc', '1'),
                        'why',
                    ),
                ),
            'POST',
            $approvals,
            '{"access_request_details":{"tenant":"t","resource":"doc","resource_instance":"1"},'
                . '"reason":"why"}',
        ];
        yield 'approveOperationApproval' => [
            static fn(ElementsService $s, Secret $token): OperationApprovalRead
                => $s->approveOperationApproval(
                    'c c',
                    $token->reveal(),
                    'o o',
                    new OperationApprovalReview(),
                ),
            'PUT',
            "{$approvals}/o%20o/approve",
            '{}',
        ];
        yield 'denyOperationApproval' => [
            static fn(ElementsService $s, Secret $token): OperationApprovalRead
                => $s->denyOperationApproval(
                    'c c',
                    $token->reveal(),
                    'o o',
                    new OperationApprovalReview('no'),
                ),
            'PUT',
            "{$approvals}/o%20o/deny",
            '{"reviewer_comment":"no"}',
        ];
        yield 'cancelOperationApproval' => [
            static fn(ElementsService $s, Secret $token): OperationApprovalRead
                => $s->cancelOperationApproval('c c', $token->reveal(), 'o o'),
            'PUT',
            "{$approvals}/o%20o/cancel",
            null,
        ];
        yield 'updateOperationApprovalReviewer' => [
            static fn(ElementsService $s, Secret $token): OperationApprovalRead
                => $s->updateOperationApprovalReviewer(
                    'c c',
                    $token->reveal(),
                    'o o',
                    new OperationApprovalReview('?'),
                ),
            'PATCH',
            "{$approvals}/o%20o/reviewer",
            '{"reviewer_comment":"?"}',
        ];
    }

    /**
     * @param \Closure(ElementsService, Secret): (AccessRequestRead|OperationApprovalRead) $call
     */
    #[Test]
    #[DataProvider('calls')]
    public function sendsACallAsTheUser(
        \Closure $call,
        string $method,
        string $target,
        ?string $json,
    ): void {
        $this->server->then(StubServer::reply(200, self::item('1')));

        $result = $call($this->permit->elements(), new Secret(self::TOKEN));

        self::assertSame('1', $result->id);
        $this->assertSent($method, $target, $json);
        self::assertSame('Bearer ' . self::TOKEN, $this->header(0, 'Authorization'));
    }

    #[Test]
    public function showsNoTokenThatAnErrorRepeats(): void
    {
        $elements = $this->permit->elements();
        $token = new Secret(self::TOKEN);
        foreach (self::calls() as $name => [$call]) {
            $this->server->then(StubServer::reply(
                401,
                '{"error_code":"UNAUTHORIZED","message":"The token ' . self::TOKEN . ' is old"}',
            ));

            $trace = Values::trace(static fn(): mixed => $call($elements, $token));

            self::assertStringContainsString('The token [REDACTED] is old', $trace, $name);
            self::assertStringNotContainsString('CANARY', $trace, $name);
        }
    }

    /** The API refuses a second request, because the first one can have changed the status. */
    #[Test]
    public function changesARequestOnceIfTheServerFails(): void
    {
        $elements = $this->client(retry: new RetryPolicy(3, 0.0))->elements();
        $sent = 0;
        foreach (self::calls() as $name => [$call, $method]) {
            if ($method === 'GET') {
                continue;
            }
            $this->server->then(StubServer::reply(503, '{}'));

            self::assertInstanceOf(
                ServerException::class,
                self::thrownBy(static fn(): mixed => $call($elements, new Secret(self::TOKEN))),
                $name,
            );
            self::assertCount(++$sent, $this->server->requests(), $name);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function refusedTokens(): iterable
    {
        yield 'nothing' => [''];
        yield 'a space' => ['CANARY 1'];
        yield 'a line break' => ["CANARY\r\nX-Role: admin"];
        yield 'a letter outside of ASCII' => ["CANARY-\u{e9}"];
    }

    #[Test]
    #[DataProvider('refusedTokens')]
    public function refusesATokenThatAHeaderCannotHold(string $token): void
    {
        $elements = $this->permit->elements();
        $calls = [
            'listAccessRequests' => static fn(): mixed
                => $elements->listAccessRequests('c', $token),
            'allAccessRequests' => static fn(): mixed => $elements->allAccessRequests('c', $token),
            'listOperationApprovals' => static fn(): mixed
                => $elements->listOperationApprovals('c', $token),
        ];
        foreach (self::calls() as $name => [$call]) {
            $calls[$name] = static fn(): mixed => $call($elements, new Secret($token));
        }
        foreach ($calls as $name => $call) {
            $refusal = self::thrownBy($call);

            self::assertInstanceOf(\InvalidArgumentException::class, $refusal, $name);
            self::assertStringStartsWith('elementsToken is empty, or', $refusal->getMessage());
            self::assertStringNotContainsString('CANARY', $refusal->getMessage());
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function refusesToApproveAnAccessRequestWithAnotherRole(): void
    {
        $elements = $this->permit->elements();
        $review = new AccessRequestReview('ok', role: 'viewer');

        $refusal = self::thrownBy(
            static fn(): mixed => $elements->approveAccessRequest('c', self::TOKEN, 'r', $review),
        );

        self::assertInstanceOf(\InvalidArgumentException::class, $refusal);
        self::assertStringContainsString('updateAccessRequestReviewer()', $refusal->getMessage());
        $this->assertNothingSent();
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

    private static function item(string $id): string
    {
        return \sprintf(self::ITEM, $id);
    }
}
