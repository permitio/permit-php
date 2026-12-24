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

    /**
     * @param string $action The name of the action, such as `read`
     * @param AuthZenResource $resource One object, or a whole type. Name its tenant.
     * @param array<string, mixed> $context What the policy can read. It is merged with the context
     *     of the client, and wins.
     * @throws \InvalidArgumentException If the action is blank or not valid UTF-8, or the context
     *     is a list
     */
    public function __construct(
        public AuthZenSubject $subject,
        public string $action,
        public AuthZenResource $resource,
        #[\SensitiveParameter]
        public array $context = [],
    ) {
        Arguments::text('action', $action);
        Write::map('context', $context);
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
