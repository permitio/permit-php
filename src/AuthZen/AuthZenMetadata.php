<?php

declare(strict_types=1);

namespace Permit\AuthZen;

use Permit\Internal\Json\Read;
use Permit\Model;

/**
 * The addresses of the AuthZEN API, as the PDP writes them. Behind a proxy they can have another
 * scheme or host than the PDP URL of the client, which never sends anything to them.
 */
final readonly class AuthZenMetadata extends Model
{
    /** @internal */
    public function __construct(
        public string $policyDecisionPoint,
        public string $accessEvaluationEndpoint,
        public string $accessEvaluationsEndpoint,
        public string $searchSubjectEndpoint,
        public string $searchActionEndpoint,
        public string $searchResourceEndpoint,
    ) {}

    /** @internal */
    public static function read(mixed $value, string $path): self
    {
        $in = Read::fields($value, $path);

        return new self(
            $in->required('policy_decision_point', Read::string(...)),
            $in->required('access_evaluation_endpoint', Read::string(...)),
            $in->required('access_evaluations_endpoint', Read::string(...)),
            $in->required('search_subject_endpoint', Read::string(...)),
            $in->required('search_action_endpoint', Read::string(...)),
            $in->required('search_resource_endpoint', Read::string(...)),
        );
    }

    /** @internal */
    public function wire(): array
    {
        return [
            'policy_decision_point' => $this->policyDecisionPoint,
            'access_evaluation_endpoint' => $this->accessEvaluationEndpoint,
            'access_evaluations_endpoint' => $this->accessEvaluationsEndpoint,
            'search_subject_endpoint' => $this->searchSubjectEndpoint,
            'search_action_endpoint' => $this->searchActionEndpoint,
            'search_resource_endpoint' => $this->searchResourceEndpoint,
        ];
    }
}
