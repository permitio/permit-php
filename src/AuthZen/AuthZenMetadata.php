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
        /** The base URL of the PDP, with which the other URLs start. */
        public string $policyDecisionPoint,
        /** The URL for one decision, with the path `/access/v1/evaluation`. */
        public string $accessEvaluationEndpoint,
        /** The URL for several decisions in one request, with the path `/access/v1/evaluations`. */
        public string $accessEvaluationsEndpoint,
        /**
         * The URL that lists the subjects that may do an action on a resource, with the path
         * `/access/v1/search/subject`.
         */
        public string $searchSubjectEndpoint,
        /**
         * The URL that lists the actions that the roles of a subject on a resource allow, with the
         * path `/access/v1/search/action`.
         */
        public string $searchActionEndpoint,
        /**
         * The URL that lists the resources on which a subject has a role, with the path
         * `/access/v1/search/resource`.
         */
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
