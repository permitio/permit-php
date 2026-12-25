<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\Exception\ApiException;
use Permit\Exception\ConflictException;
use Permit\Exception\ConnectionException;
use Permit\Exception\FieldError;
use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\RateLimitedException;
use Permit\Exception\ServerException;
use Permit\Exception\TimeoutException;
use Permit\Exception\UnauthorizedException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Exception\ValidationException;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Deadline;
use Permit\Internal\Http\Endpoint;
use Permit\Internal\Http\NoReply;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Reply;
use Permit\Internal\Http\RetryAfter;
use Permit\Internal\Http\Route;

/** @internal Makes every exception for one call to one server, without credentials. */
final readonly class Failures
{
    private const string CONTAINER_ONLY
        = 'Only the PDP container serves this call. The cloud PDP does not';
    private const string ALL_TENANTS_ELSEWHERE = '. There, getUserPermissions without tenants'
        . " returns the user's permissions in every tenant";
    private const string APPROVAL_REFUSED = 'Check that the invite is not approved already, and'
        . ' that the email is that of the invite';
    private const int MAX_LISTED_FIELDS = 10;

    /** Such as "Proxy-Authorization". Everything under it is hidden. */
    private const string CREDENTIAL_NAME = '/authorization[^\p{L}\p{N}]*\z/iu';

    private Route $route;

    private Redactor $redactor;

    public function __construct(private Endpoint $endpoint, Call $call)
    {
        $this->route = $call->route;
        $this->redactor = $endpoint->redactor->with($call->secrets());
    }

    /** Returns the exception for a reply with another status than 200 to 299. */
    public function refused(
        #[\SensitiveParameter]
        Reply $reply,
    ): ApiException|UnexpectedResponseException {
        $status = $reply->status;
        if ($status >= 300 && $status < 400) {
            return $this->unexpected($reply, 'a redirect, which the client does not follow');
        }
        $error = ErrorBody::parse($reply->body);
        $fields = array_map($this->cleanField(...), $error->fields);
        // The text of this reply can have personal data, such as an email.
        $isPrivate = $status === 400 && $this->route->operation === 'approve_user_invite';
        $common = [
            $this->route->operation,
            $status,
            $this->clean($error->code),
            $this->detail($error, $fields),
            $this->clean($error->id) ?? $this->requestId($reply),
            $error->additionalInfo === null ? null : $this->cleanItems($error->additionalInfo),
            $isPrivate ? self::APPROVAL_REFUSED : $this->hint($reply, $error),
        ];

        return match (true) {
            $status === 401 => new UnauthorizedException(...$common),
            $status === 403 => new ForbiddenException(...$common),
            $status === 404 => new NotFoundException(...$common),
            $status === 409 => new ConflictException(...$common),
            $status === 422 => new ValidationException(...$common, errors: $fields),
            $status === 429 => new RateLimitedException(
                ...$common,
                retryAfter: RetryAfter::seconds($reply->headers['retry-after'] ?? null, time()),
            ),
            $status >= 500 && $status <= 599 => new ServerException(...$common),
            default => new ApiException(...$common, isPrivate: $isPrivate),
        };
    }

    /**
     * Returns the exception for a reply that the client can't use.
     *
     * @param string $why What is wrong, in the words of the client
     */
    public function unexpected(
        #[\SensitiveParameter]
        Reply $reply,
        #[\SensitiveParameter]
        string $why,
    ): UnexpectedResponseException {
        return new UnexpectedResponseException(
            $this->route->operation,
            "unexpected reply with status {$reply->status} from {$this->server()}: "
                . $this->redactor->clean($why),
            $reply->status,
            $this->requestId($reply),
        );
    }

    /** Returns the exception for a call that ended without a complete reply. */
    public function noReply(
        #[\SensitiveParameter]
        NoReply $end,
        Deadline $deadline,
    ): ConnectionException {
        if ($end->closed) {
            return new ConnectionException($this->route->operation, $end->getMessage());
        }
        if ($end->timedOut) {
            $limit = (int) round($deadline->seconds * 1000);

            return new TimeoutException(
                $this->route->operation,
                "no complete reply from {$this->server()} within {$limit} ms."
                    . " {$this->whatToCheck()}",
            );
        }

        return new ConnectionException(
            $this->route->operation,
            "no reply from {$this->server()} ({$this->redactor->clean($end->getMessage())})."
                . " {$this->whatToCheck()}",
        );
    }

    private function server(): string
    {
        return ($this->endpoint->isPdp ? 'the PDP at ' : 'the Permit API at ')
            . $this->redactor->clean($this->endpoint->address);
    }

    private function whatToCheck(): string
    {
        return match (true) {
            !$this->endpoint->isPdp => 'Check the API URL, and that this machine can reach it',
            $this->endpoint->isCloudPdp => 'Check that this machine can reach it',
            default => 'Check that the PDP is running, and that the PDP URL is right'
                . ($this->endpoint->isLoopback
                    ? '. Inside a container, localhost is that container and not its host'
                    : ''),
        };
    }

    private function hint(#[\SensitiveParameter] Reply $reply, ErrorBody $error): ?string
    {
        if (!$this->endpoint->isPdp) {
            return $reply->status === 404 && $error->isUnknownPath
                ? 'If the object exists, check the API URL: the API answers an unknown path like'
                    . ' this too'
                : null;
        }
        // The cloud PDP gives no body for a route that it doesn't serve. With a body, the object
        // doesn't exist.
        $notServed = match ($reply->status) {
            404 => !$reply->cut && trim($reply->body) === '',
            405, 501 => true,
            default => false,
        };

        return match (true) {
            $reply->status === 401, $reply->status === 403 => $this->endpoint->isCloudPdp
                ? 'Check the API key'
                : 'Check that the PDP runs with the same API key as this client',
            $reply->status === 424
                => 'Permit made the change, and it did not reach the PDP within the wait',
            $notServed && $this->route->containerOnly => self::CONTAINER_ONLY
                . ($this->route->operation === 'check_in_all_tenants'
                    ? self::ALL_TENANTS_ELSEWHERE
                    : ''),
            default => null,
        };
    }

    /** @param list<FieldError> $fields */
    private function detail(ErrorBody $error, array $fields): ?string
    {
        $message = $this->clean($error->message);
        if ($fields === []) {
            return $message ?? $this->clean($error->title);
        }
        $listed = array_map(
            static fn(FieldError $field): string => $field->location === ''
                ? $field->message
                : "{$field->location}: {$field->message}",
            \array_slice($fields, 0, self::MAX_LISTED_FIELDS),
        );
        $more = \count($fields) - \count($listed);
        if ($more > 0) {
            $listed[] = "and {$more} more";
        }

        return $this->clean(($message === null ? '' : "{$message} ") . implode('; ', $listed));
    }

    private function requestId(#[\SensitiveParameter] Reply $reply): ?string
    {
        return $this->clean($reply->headers['x-request-id'] ?? null);
    }

    private function clean(#[\SensitiveParameter] ?string $text): ?string
    {
        $cleaned = $text === null ? '' : $this->redactor->clean($text);

        return $cleaned === '' ? null : $cleaned;
    }

    private function cleanField(#[\SensitiveParameter] FieldError $field): FieldError
    {
        return new FieldError(
            $this->redactor->clean($field->location),
            $this->redactor->clean($field->message),
            $this->clean($field->type),
        );
    }

    /**
     * @param array<array-key, mixed> $items
     * @return array<array-key, mixed>
     */
    private function cleanItems(#[\SensitiveParameter] array $items): array
    {
        $cleaned = [];
        // Any other integer is a name such as "12", which PHP turned into one.
        $isList = array_is_list($items);
        foreach ($items as $name => $item) {
            // In a text the name and the value are together, and the redactor finds this itself.
            $isCredential = preg_match(self::CREDENTIAL_NAME, (string) $name) !== 0;
            $name = $isList ? $name : $this->redactor->clean((string) $name);
            $cleaned[$name] = match (true) {
                $isCredential => Redactor::HIDDEN,
                \is_string($item) => $this->redactor->clean($item),
                \is_int($item), \is_float($item) => $this->cleanNumber($item),
                \is_array($item) => $this->cleanItems($item),
                $item instanceof \stdClass => (object) $this->cleanItems((array) $item),
                default => $item,
            };
        }

        return $cleaned;
    }

    /** Returns the number, or a text if its digits hold a credential. */
    private function cleanNumber(#[\SensitiveParameter] int|float $number): int|float|string
    {
        $text = Query::decimal($number);
        $cleaned = $this->redactor->clean($text);

        return $cleaned === $text ? $number : $cleaned;
    }
}
