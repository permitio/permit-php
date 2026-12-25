<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Dump;
use Permit\Internal\Http\Query;
use Permit\Model\AuditLogQueryType;
use Permit\NotSet;

/**
 * Which audit logs {@see \Permit\Service\AuditLogsService} lists. Without a value, it lists those
 * of all checks.
 */
final readonly class AuditLogFilter
{
    private const string FIRST_SECOND = '1';
    /** The end of the year 9999. */
    private const string LAST_SECOND = '253402300799';

    /**
     * @param string|NotSet $pdpId Lists only the decisions of the PDP whose configuration has this
     *     ID
     * @param list<string>|NotSet $users Lists only decisions about some users: the key, the email
     *     or the name of each, in full. The API searches for each value in all three, so it can
     *     also find other users: `ann@acme.com` finds `joann@acme.com`, and `123` finds `5123`.
     *     Compare {@see \Permit\Model\AuditLogRead::$userKey} of each audit log if you need exactly
     *     these users. For a value of fewer than 3 characters, the API can return an empty list
     *     although there are decisions.
     * @param bool|NotSet $decision Lists only decisions with one result: true for allowed, or false
     *     for denied
     * @param list<string>|NotSet $resources Lists only decisions about the resource types with
     *     these keys, such as `document`. The API cannot list the decisions about one resource
     *     instance.
     * @param string|NotSet $tenant Lists only decisions in the tenant with this key
     * @param string|NotSet $action Lists only decisions about the action with this key. Use this
     *     only for a key without capital letters and hyphens. For another key, such as `createUser`
     *     or `read-all`, the API can return an empty list although there are decisions. List those
     *     without this filter, and compare {@see \Permit\Model\AuditLogRead::$action} of each audit
     *     log. Compare it also if you need exactly one action: `read` can find `Read` and
     *     `read-all` too.
     * @param \DateTimeInterface|NotSet $from Lists only decisions from this time on. The API takes
     *     whole seconds, so a time within a second is moved back to its start.
     * @param \DateTimeInterface|NotSet $to Lists only decisions up to this time, which cannot be
     *     before $from. A time within a second is moved on to its end.
     * @param AuditLogQueryType|string|NotSet $queryType Lists the answers to one kind of query.
     *     Without it, that is `check`, which includes bulk checks. `none` lists every kind.
     */
    public function __construct(
        public string|NotSet $pdpId = NotSet::Value,
        #[\SensitiveParameter]
        public array|NotSet $users = NotSet::Value,
        public bool|NotSet $decision = NotSet::Value,
        public array|NotSet $resources = NotSet::Value,
        public string|NotSet $tenant = NotSet::Value,
        public string|NotSet $action = NotSet::Value,
        public \DateTimeInterface|NotSet $from = NotSet::Value,
        public \DateTimeInterface|NotSet $to = NotSet::Value,
        public AuditLogQueryType|string|NotSet $queryType = NotSet::Value,
    ) {}

    /**
     * Returns what var_dump() and print_r() show: "[REDACTED]" in place of the users.
     *
     * @return array<array-key, mixed>
     */
    public function __debugInfo(): array
    {
        return Dump::of(get_object_vars($this), 'users');
    }

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8, a list is empty or
     *     has something else than texts, or $to is before $from
     */
    public function query(): Query
    {
        if (
            $this->from instanceof \DateTimeInterface
            && $this->to instanceof \DateTimeInterface
            && $this->to < $this->from
        ) {
            throw new \InvalidArgumentException('to is before from.');
        }

        return Query::of([
            'pdp_id' => Arguments::filterText('pdpId', $this->pdpId),
            'users' => Arguments::filterTexts('users', $this->users),
            'decision' => $this->decision,
            'resources' => Arguments::filterTexts('resources', $this->resources),
            'tenant' => Arguments::filterText('tenant', $this->tenant),
            'action' => Arguments::filterText('action', $this->action),
            ...$this->times(),
            'query' => Arguments::filterText('queryType', $this->queryType),
        ]);
    }

    /**
     * Returns both times or none. The API ignores one time without the other, so an open side gets
     * the first or the last second.
     *
     * @return array<string, string>
     */
    private function times(): array
    {
        if ($this->from === NotSet::Value && $this->to === NotSet::Value) {
            return [];
        }

        return [
            'timestamp_from' => $this->from instanceof \DateTimeInterface
                ? self::seconds($this->from, roundUp: false)
                : self::FIRST_SECOND,
            'timestamp_to' => $this->to instanceof \DateTimeInterface
                ? self::seconds($this->to, roundUp: true)
                : self::LAST_SECOND,
        ];
    }

    /**
     * Returns the seconds since 1970, but at least 1, because the API ignores both times if one of
     * them is 0.
     */
    private static function seconds(\DateTimeInterface $time, bool $roundUp): string
    {
        $isWhole = $time->format('u') === '000000';

        return (string) max(1, $time->getTimestamp() + ($roundUp && !$isWhole ? 1 : 0));
    }
}
