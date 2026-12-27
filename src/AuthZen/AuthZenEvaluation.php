<?php

declare(strict_types=1);

namespace Permit\AuthZen;

use Permit\Internal\Arguments;
use Permit\Internal\Json\Write;
use Permit\Model;

/**
 * A question to the PDP, in the words of AuthZEN: may this subject do this action on this resource?
 */
final readonly class AuthZenEvaluation extends Model
{
    protected const array HIDDEN = ['context'];

    public AuthZenSubject $subject;

    public string $action;

    public AuthZenResource $resource;

    /** @var array<string, mixed> */
    public array $context;

    /**
     * @param AuthZenSubject $subject Who wants to do the action
     * @param string $action The name of the action, such as `read`
     * @param AuthZenResource $resource One object, or a whole type. Name its tenant.
     * @param array<string, mixed> $context What the policy can read. It is merged with the context
     *     of the client, and wins.
     * @throws \InvalidArgumentException If the action is blank or not valid UTF-8, or the context
     *     is a list or has too many levels
     */
    public function __construct(
        AuthZenSubject $subject,
        string $action,
        AuthZenResource $resource,
        #[\SensitiveParameter]
        array $context = [],
    ) {
        $this->subject = $subject;
        $this->action = Arguments::text('action', $action);
        $this->resource = $resource;
        $this->context = Write::copied('context', $context);
    }

    /** @internal */
    public function wire(): array
    {
        return [
            'subject' => $this->subject,
            'action' => ['name' => $this->action],
            'resource' => $this->resource,
            'context' => Write::unlessEmpty($this->context),
        ];
    }
}
