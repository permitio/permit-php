<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\AuthZen\AuthZenDecision;
use Permit\AuthZen\AuthZenEvaluation;
use Permit\AuthZen\AuthZenMetadata;
use Permit\AuthZen\AuthZenResource;
use Permit\AuthZen\AuthZenSubject;
use Permit\Exception\PermitException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Internal\Arguments;
use Permit\Internal\Caller;
use Permit\Internal\Context;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Internal\Json\InvalidReply;
use Permit\Internal\Json\Read;
use Permit\Internal\Json\Write;

/**
 * The AuthZEN Authorization API of the PDP, for an application that already uses its terms.
 * {@see \Permit\Permit::check()} and the other checks ask the same PDP.
 *
 * Every request sends the context of the client. None sends its default tenant, so name the tenant
 * in each resource.
 *
 * The searches read every page and return all results. One timeout covers all pages.
 */
final readonly class AuthZenService
{
    /** @internal */
    public function __construct(private Caller $pdp, private Context $context) {}

    /**
     * Returns the addresses of the API, as the PDP writes them. The cloud PDP answers this without
     * checking the API key.
     *
     * @throws PermitException If the call fails
     */
    public function metadata(): AuthZenMetadata
    {
        $route = Route::get('authzen_metadata', '/.well-known/authzen-configuration');

        return $this->pdp->call(Call::of($route), AuthZenMetadata::read(...));
    }

    /**
     * Returns whether a subject may do an action on a resource.
     *
     * ```php
     * use Permit\AuthZen\AuthZenEvaluation;
     * use Permit\AuthZen\AuthZenResource;
     * use Permit\AuthZen\AuthZenSubject;
     *
     * $alice = new AuthZenSubject('user', 'alice');
     * $report = new AuthZenResource('document', 'report-7', tenant: 'acme');
     * $question = new AuthZenEvaluation($alice, 'read', $report);
     *
     * if ($permit->authZen()->evaluation($question)->allowed) {
     *     echo "Alice may read the report\n";
     * }
     * ```
     *
     * @param AuthZenEvaluation $evaluation Who wants to do what. Name the tenant of the resource.
     * @return AuthZenDecision The decision. Every failure throws.
     * @throws \InvalidArgumentException If JSON has no form for a value
     * @throws UnexpectedResponseException If the reply is not a decision
     * @throws PermitException If the call fails for another reason
     */
    public function evaluation(AuthZenEvaluation $evaluation): AuthZenDecision
    {
        $call = Call::of(Route::decision('authzen_evaluation', '/access/v1/evaluation'))
            ->withBody('evaluation', $this->question($evaluation));

        return $this->pdp->call($call, AuthZenDecision::read(...));
    }

    /**
     * Asks several questions with one request.
     *
     * @param list<AuthZenEvaluation> $evaluations Without any, the call sends nothing
     * @return list<AuthZenDecision> One decision for each question, in the same order
     * @throws \InvalidArgumentException If the list is not one of evaluations, or JSON has no form
     *     for a value
     * @throws UnexpectedResponseException If the reply does not have one decision for each question
     * @throws PermitException If the call fails for another reason
     */
    public function evaluations(array $evaluations): array
    {
        $questions = array_map(
            $this->question(...),
            Arguments::models('evaluations', AuthZenEvaluation::class, $evaluations),
        );
        if ($questions === []) {
            $this->pdp->requireOpen();

            return [];
        }
        $call = Call::of(Route::decision('authzen_evaluations', '/access/v1/evaluations'))
            ->withBody('body', ['evaluations' => $questions]);

        return $this->pdp->call($call, self::readDecisions(\count($questions)));
    }

    /**
     * Returns the subjects who may do an action on a resource.
     *
     * The PDP finds users, whatever the type is, and nobody for a resource without a tenant. The
     * PDP container finds a user whom only an attribute-based rule allows if the context has
     * `enable_abac_authorized_users` set to true. The cloud PDP never does.
     *
     * @param string $subjectType The type of the subjects, such as `user`
     * @param string $action The name of the action, such as `read`
     * @param AuthZenResource $resource One object or a whole type, with its tenant
     * @param array<string, mixed> $context What the PDP can read. It is merged with the context of
     *     the client, and wins. Your own policy code cannot read it here.
     * @return list<AuthZenSubject>
     * @throws \InvalidArgumentException If a text is blank, or JSON has no form for a value
     * @throws UnexpectedResponseException If the reply is not a list of subjects
     * @throws PermitException If the call fails for another reason
     */
    public function searchSubjects(
        string $subjectType,
        string $action,
        AuthZenResource $resource,
        #[\SensitiveParameter]
        array $context = [],
    ): array {
        $question = [
            'subject' => ['type' => Arguments::text('subject type', $subjectType)],
            'action' => ['name' => Arguments::text('action', $action)],
            'resource' => self::resource($resource),
        ];

        return $this->search(
            Route::decision('authzen_search_subjects', '/access/v1/search/subject'),
            $this->context->addTo($question, $context),
            AuthZenSubject::read(...),
        );
    }

    /**
     * Returns the objects of a type on which a subject has a role.
     *
     * This is not a decision. The PDP does not look at the action: it finds each object on which
     * the subject has a role, whatever the role allows, and none that only a role in the tenant
     * allows. Ask {@see AuthZenService::evaluations()} about the objects before you allow anything.
     *
     * A result does not name the tenant of the object, and an evaluation needs it. Create an
     * {@see AuthZenResource} with the type and the ID of the result, and the tenant.
     * {@see \Permit\Permit::getUserPermissions()} names the tenant of each object.
     *
     * The properties of a result are the stored attributes of the object. One with the name
     * `tenant` is left out, because an evaluation would take it for the tenant. Leave the
     * properties out of an evaluation too. In the PDP container, they would win over the attributes
     * that the object has by then, and over those that your own policy code sets.
     *
     * @param AuthZenSubject $subject The user who has a role on the objects
     * @param string $action The name of the action, which AuthZEN requires
     * @param string $resourceType The key of the resource type, such as `document`
     * @param array<string, mixed> $context What the PDP can read. It is merged with the context of
     *     the client, and wins. Your own policy code cannot read it here.
     * @return list<AuthZenResource>
     * @throws \InvalidArgumentException If a text is blank, the type has a colon, or JSON has no
     *     form for a value
     * @throws UnexpectedResponseException If the reply is not a list of objects
     * @throws PermitException If the call fails for another reason
     */
    public function searchResources(
        AuthZenSubject $subject,
        string $action,
        string $resourceType,
        #[\SensitiveParameter]
        array $context = [],
    ): array {
        $question = [
            'subject' => self::subject($subject),
            'action' => ['name' => Arguments::text('action', $action)],
            'resource' => new AuthZenResource($resourceType),
        ];

        return $this->search(
            Route::decision('authzen_search_resources', '/access/v1/search/resource'),
            $this->context->addTo($question, $context),
            AuthZenResource::read(...),
        );
    }

    /**
     * Returns the actions that the roles of a subject on a resource allow. The PDP leaves out what
     * a role in the tenant allows.
     *
     * For a whole type, the result has each action that the subject may do on at least one object
     * of the type. Ask {@see AuthZenService::evaluation()} about an object before you allow
     * anything on it.
     *
     * Pass a resource without a tenant here, because the PDP container can find nothing with one.
     * An evaluation needs it.
     *
     * @param AuthZenSubject $subject The user who has the roles
     * @param AuthZenResource $resource One object, or a whole type
     * @param array<string, mixed> $context What the PDP can read. It is merged with the context of
     *     the client, and wins. Your own policy code cannot read it here.
     * @return list<string> The actions, each with its resource type, such as `document:read`. An
     *     evaluation takes only the part after the colon.
     * @throws \InvalidArgumentException If JSON has no form for a value
     * @throws UnexpectedResponseException If the reply is not a list of actions
     * @throws PermitException If the call fails for another reason
     */
    public function searchActions(
        AuthZenSubject $subject,
        AuthZenResource $resource,
        #[\SensitiveParameter]
        array $context = [],
    ): array {
        $question = [
            'subject' => self::subject($subject),
            'resource' => self::resource($resource),
        ];

        return $this->search(
            Route::decision('authzen_search_actions', '/access/v1/search/action'),
            $this->context->addTo($question, $context),
            static fn(mixed $value, string $path): string => Read::fields($value, $path)
                ->required('name', Read::string(...)),
        );
    }

    // Requests

    /** @return array<string, mixed> */
    private function question(AuthZenEvaluation $evaluation): array
    {
        $question = [
            'subject' => self::subject($evaluation->subject),
            'action' => ['name' => $evaluation->action],
            'resource' => self::resource($evaluation->resource),
        ];

        return $this->context->addTo($question, $evaluation->context);
    }

    /** Refuses a list of properties. Only here, because stored attributes can have any names. */
    private static function subject(AuthZenSubject $subject): AuthZenSubject
    {
        Write::map('subject properties', $subject->properties);

        return $subject;
    }

    private static function resource(AuthZenResource $resource): AuthZenResource
    {
        Write::map('resource properties', $resource->properties);

        return $resource;
    }

    /**
     * Reads every page of a search, within the time limit of one call.
     *
     * @template T
     * @param array<string, mixed> $question
     * @param callable(mixed, string): T $result
     * @return list<T>
     */
    private function search(
        Route $route,
        #[\SensitiveParameter]
        array $question,
        callable $result,
    ): array {
        $this->pdp->requireOpen();
        $pdp = $this->pdp->until($this->pdp->deadline());
        $pages = [];
        $tokens = [];
        $token = null;
        do {
            $page = $token === null ? [] : ['page' => ['next_token' => $token]];
            $call = Call::of($route)->withBody('query', [...$question, ...$page]);
            [$pages[], $token] = $pdp->call($call, self::readPage($result, $tokens));
            $tokens[] = $token;
        } while ($token !== null);

        return array_merge(...$pages);
    }

    // Replies

    /** @return \Closure(mixed, string): list<AuthZenDecision> */
    private static function readDecisions(int $questions): \Closure
    {
        return static function (
            #[\SensitiveParameter]
            mixed $value,
            string $path,
        ) use ($questions): array {
            $decisions = Read::fields($value, $path)
                ->required('evaluations', Read::listOf(AuthZenDecision::read(...)));
            $count = \count($decisions);

            return $count === $questions
                ? $decisions
                : throw new InvalidReply(
                    "the reply has {$count} decisions for {$questions} questions",
                );
        };
    }

    /**
     * Reads a page of results, and the token of the next page. With a token that it had before, a
     * search would never end.
     *
     * @template T
     * @param callable(mixed, string): T $result
     * @param list<string|null> $before The tokens of the pages so far
     * @return \Closure(mixed, string): array{list<T>, string|null}
     */
    private static function readPage(callable $result, array $before): \Closure
    {
        return static function (
            #[\SensitiveParameter]
            mixed $value,
            string $path,
        ) use ($result, $before): array {
            $in = Read::fields($value, $path);
            $results = $in->required('results', Read::listOf($result));
            $token = $in->optional('page', static fn(mixed $page, string $path): ?string
                => Read::fields($page, $path)->optional('next_token', Read::string(...)));
            if ($token === null || $token === '') {
                return [$results, null];
            }

            return \in_array($token, $before, true)
                ? throw new InvalidReply('the reply names a next page that it named before')
                : [$results, $token];
        };
    }
}
