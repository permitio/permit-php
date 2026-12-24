<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

use Permit\Exception\ApiException;
use Permit\Exception\ConflictException;
use Permit\Exception\ConnectionException;
use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\RateLimitedException;
use Permit\Exception\ServerException;
use Permit\Exception\TimeoutException;
use Permit\Exception\UnauthorizedException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Exception\ValidationException;
use Permit\Model;
use Permit\NotSet;
use Permit\Page;
use Permit\Paged;
use Permit\ProxyConfigSecret;
use Permit\Scope;
use Permit\Secret;
use Permit\UserSyncResult;

/** Writes what a call gave in the form of the wire cases, and collects what the SDK shows. */
final class Result
{
    /** Returns a result with the names of the API, for json_encode(). */
    public static function of(mixed $value): mixed
    {
        return match (true) {
            $value === null, \is_scalar($value) => $value,
            \is_array($value) => array_is_list($value)
                ? array_map(self::of(...), $value)
                : self::data($value),
            $value instanceof \stdClass => self::data((array) $value),
            $value instanceof Secret => (object) ['$secret_value' => $value->reveal()],
            $value instanceof ProxyConfigSecret => self::of($value->wire()),
            $value instanceof Model => self::fields((array) $value->jsonSerialize()),
            $value instanceof Paged => array_map(self::of(...), iterator_to_array($value, false)),
            $value instanceof Page => self::fields([
                'items' => $value->items,
                'total_count' => $value->totalCount,
                'page_count' => $value->pageCount,
            ]),
            $value instanceof Scope => self::fields([
                'project' => $value->project,
                'environment' => $value->environment,
            ]),
            $value instanceof UserSyncResult => self::fields([
                'user' => $value->user,
                'created' => $value->created,
            ]),
            default => throw new BadCase('A result has a ' . get_debug_type($value) . '.'),
        };
    }

    /**
     * Returns an error with its kind, which comes from its class and never from its message.
     *
     * @param bool $opening Whether the client was not there yet
     * @return array<string, mixed>
     */
    public static function failure(\Throwable $error, bool $opening): array
    {
        $kind = match (true) {
            $error instanceof UnauthorizedException => 'unauthorized',
            $error instanceof ForbiddenException => 'forbidden',
            $error instanceof NotFoundException => 'not_found',
            $error instanceof ConflictException => 'conflict',
            $error instanceof ValidationException => 'validation',
            $error instanceof RateLimitedException => 'rate_limited',
            $error instanceof ServerException => 'server',
            $error instanceof ApiException => 'api',
            $error instanceof TimeoutException => 'timeout',
            $error instanceof ConnectionException => 'connection',
            $error instanceof UnexpectedResponseException => 'unexpected_response',
            $error instanceof \InvalidArgumentException, $error::class === \LogicException::class
                => $opening ? 'invalid_config' : 'invalid_argument',
            default => 'other',
        };
        $failure = ['kind' => $kind, 'message' => $error->getMessage()];
        if ($error instanceof ApiException || $error instanceof UnexpectedResponseException) {
            $failure += ['status' => $error->status, 'request_id' => $error->requestId];
        }
        if ($error instanceof ApiException) {
            $info = $error->additionalInfo;
            $failure['code'] = $error->errorCode;
            $failure['details'] = $info === null ? null : self::data($info);
        }

        return $failure;
    }

    /**
     * Returns the forms in which PHP prints each object of the SDK in a value. Of var_export() and
     * json_encode(), the SDK says that they show personal data.
     *
     * @return list<string>
     */
    public static function shown(mixed $value): array
    {
        if (\is_array($value)) {
            return array_merge(...array_map(self::shown(...), array_values($value)));
        }
        if (
            !\is_object($value)
            || !str_starts_with($value::class, 'Permit\\')
            || $value === NotSet::Value
        ) {
            return [];
        }
        ob_start();
        var_dump($value);
        $forms = [(string) ob_get_clean(), print_r($value, true)];

        return $value instanceof \Stringable ? [...$forms, (string) $value] : $forms;
    }

    /**
     * Returns what an error and those that caused it show. The arguments in a trace are those of
     * the SDK only, because the tests around it have the secrets of the case.
     *
     * @return list<string>
     */
    public static function trace(\Throwable $error): array
    {
        $texts = [];
        for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
            array_push($texts, $cause->getMessage(), (string) $cause);
            foreach ($cause->getTrace() as $frame) {
                if (str_starts_with($frame['class'] ?? '', __NAMESPACE__)) {
                    break;
                }
                $texts[] = print_r($frame, true);
            }
        }

        return $texts;
    }

    /**
     * Returns a map of a caller. One that looks like a mark is wrapped.
     *
     * @param array<array-key, mixed> $data
     */
    private static function data(array $data): \stdClass
    {
        $fields = self::fields($data);

        return Marks::nameOfMark($data) === null ? $fields : (object) ['$data' => $fields];
    }

    /** @param array<array-key, mixed> $fields */
    private static function fields(array $fields): \stdClass
    {
        return (object) array_map(self::of(...), $fields);
    }
}
