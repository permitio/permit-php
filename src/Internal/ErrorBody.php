<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\Exception\FieldError;
use Permit\Internal\Json\Read;

/** @internal What an error reply says. Its texts are not clean yet, so clean each one. */
final readonly class ErrorBody
{
    private const int MAX_LEVELS = 512;
    private const int MAX_INFO_LENGTH = 64_000;
    private const int MAX_INFO_LEVELS = 50;

    /**
     * @param string|null $id What Permit support can find the request by
     * @param string|null $code Such as "NOT_FOUND"
     * @param list<FieldError> $fields The fields of the request, or the reports on its conditions
     * @param array<array-key, mixed>|null $additionalInfo
     * @param bool $isUnknownPath Whether this is what the API answers for a path without a route,
     *     and for some objects that do not exist
     */
    private function __construct(
        public ?string $id,
        public ?string $title,
        public ?string $code,
        public ?string $message,
        public array $fields,
        public ?array $additionalInfo,
        public bool $isUnknownPath,
    ) {}

    /**
     * Reads a body. One that is no JSON object, such as the page of a proxy, says nothing, and
     * neither does a field of another type. Never fails.
     */
    public static function parse(#[\SensitiveParameter] string $body): self
    {
        $value = json_decode($body, false, self::MAX_LEVELS, JSON_BIGINT_AS_STRING);
        $in = $value instanceof \stdClass ? get_object_vars($value) : [];
        $detail = $in['detail'] ?? null;
        $info = $in['additional_info'] ?? null;
        $inner = $detail instanceof \stdClass ? get_object_vars($detail) : [];

        return new self(
            self::text($in, 'id'),
            self::text($in, 'title'),
            self::text($in, 'error_code'),
            self::text($in, 'message') ?? self::text($in, 'detail') ?? self::text($inner, 'error'),
            [
                ...self::fields($detail),
                ...self::innerFields($detail),
                ...self::innerFields($info),
            ],
            self::info($info),
            isUnknownPath: $in === ['detail' => 'Not Found'],
        );
    }

    /** @param array<array-key, mixed> $in */
    private static function text(#[\SensitiveParameter] array $in, string $name): ?string
    {
        $text = $in[$name] ?? null;

        return \is_string($text) ? $text : null;
    }

    /** @return list<FieldError> Of each name in an object that can have them */
    private static function innerFields(#[\SensitiveParameter] mixed $object): array
    {
        $in = $object instanceof \stdClass ? get_object_vars($object) : [];

        return [
            ...self::fields($in['error'] ?? null),
            ...self::fields($in['errors'] ?? null),
            ...self::fields($in['reports'] ?? null),
        ];
    }

    /** @return list<FieldError> Of a list, or of an object with the names error-0, error-1 */
    private static function fields(#[\SensitiveParameter] mixed $errors): array
    {
        if ($errors instanceof \stdClass) {
            $errors = array_filter(
                get_object_vars($errors),
                static fn(int|string $name): bool => str_starts_with((string) $name, 'error-'),
                ARRAY_FILTER_USE_KEY,
            );
        }
        $fields = [];
        foreach (\is_array($errors) ? $errors : [] as $error) {
            // Another part of an error, such as "input", can repeat a credential of the caller.
            $in = $error instanceof \stdClass ? get_object_vars($error) : [];
            $message = self::text($in, 'msg') ?? self::text($in, 'message');
            if ($message !== null) {
                $fields[] = new FieldError(
                    self::text($in, 'reference')
                        ?? self::place($in['loc'] ?? $in['location'] ?? null),
                    $message,
                    self::text($in, 'type') ?? self::text($in, 'code'),
                );
            }
        }

        return $fields;
    }

    private static function place(mixed $parts): string
    {
        $known = array_filter(
            \is_array($parts) ? $parts : [],
            static fn(mixed $part): bool => \is_string($part) || \is_int($part),
        );

        return implode('.', $known);
    }

    /** @return array<array-key, mixed>|null Null if it is no object, or a very large one */
    private static function info(#[\SensitiveParameter] mixed $info): ?array
    {
        if (!$info instanceof \stdClass) {
            return null;
        }
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        $text = json_encode($info, $flags, self::MAX_INFO_LEVELS);

        return $text === false || \strlen($text) > self::MAX_INFO_LENGTH
            ? null
            : Read::object($info, 'additional_info');
    }
}
