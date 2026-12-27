<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\AuditLogFilter;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Model\AuditLogDetailedRead;
use Permit\Model\AuditLogRead;
use Permit\Page;
use Permit\Paged;

/**
 * The audit logs of an environment, which record the decisions of its PDPs. A decision appears here
 * some time after the PDP made it.
 *
 * An audit log holds what the application sent to the PDP, such as the attributes of a user. Its
 * text form leaves these values out, and still shows keys.
 */
final readonly class AuditLogsService
{
    private const string AUDIT_LOGS = '/v2/pdps/{proj_id}/{env_id}/audit_logs';
    private const string AUDIT_LOG = self::AUDIT_LOGS . '/{log_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the audit logs, with the newest first.
     *
     * The API gives only the first 10,000 audit logs of a list. It answers a page that would end
     * after them with status 400, also if the page starts before. Use the filter to read others,
     * such as its $from and $to.
     *
     * @param AuditLogFilter|null $filter Which audit logs to list. Null lists those of all checks.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many audit logs a page has, up to 100. Null leaves it to the
     *     API, which then gives 30.
     * @return Page<AuditLogRead>
     * @throws \InvalidArgumentException If a list of the filter is empty, one of its texts is
     *     blank, or its $to is before its $from
     * @throws PermitException If the call fails
     */
    public function list(?AuditLogFilter $filter = null, int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(self::listing($filter), AuditLogRead::read(...), $page, $perPage);
    }

    /**
     * Returns all audit logs that match, with the newest first. Only reading them sends requests,
     * one for each page.
     *
     * With the default size of a page, this reads up to 9,900 audit logs to the end. If there are
     * more, the loop goes on until {@see AuditLogsService::list()} cannot reach the next page, and
     * then throws an {@see \Permit\Exception\ApiException} with status 400. That can be after the
     * last audit log, because only an empty page ends the list. With a size that does not divide
     * 10,000, the last audit logs before the limit can be missing. Use $from and $to of the filter
     * to read a shorter time.
     *
     * @param AuditLogFilter|null $filter Which audit logs to list. Null lists those of all checks.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many audit logs a request reads. Null and any number above 100
     *     mean 100.
     * @return Paged<AuditLogRead> A loop over it throws a PermitException if a request fails.
     * @throws \InvalidArgumentException If a list of the filter is empty, one of its texts is
     *     blank, or its $to is before its $from
     */
    public function all(?AuditLogFilter $filter = null, int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(self::listing($filter), AuditLogRead::read(...), $page, $perPage);
    }

    /**
     * Reads an audit log with the decision log of the policy engine. For a short time, there can be
     * no such audit log here although {@see AuditLogsService::list()} has returned it. Then try
     * again.
     *
     * @param string $auditLogId The ID from {@see AuditLogRead::$id}
     * @throws NotFoundException If there is no such audit log
     * @throws PermitException If the call fails
     */
    public function get(string $auditLogId): AuditLogDetailedRead
    {
        $call = Call::inScope(Route::get('get_detailed_audit_log', self::AUDIT_LOG), $auditLogId);

        return $this->api->call($call, AuditLogDetailedRead::read(...));
    }

    private static function listing(?AuditLogFilter $filter): Call
    {
        return Call::inScope(Route::get('list_audit_logs', self::AUDIT_LOGS))
            ->withQuery(($filter ?? new AuditLogFilter())->query());
    }
}
