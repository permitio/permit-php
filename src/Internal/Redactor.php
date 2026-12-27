<?php

declare(strict_types=1);

namespace Permit\Internal;

/**
 * Removes credentials from a text of a reply, of curl or of the environment. It finds a credential
 * as it is, inside JSON and in a URL, and no form that was changed in another way.
 *
 * @internal
 */
final readonly class Redactor
{
    public const string HIDDEN = '[REDACTED]';

    private const string FAILED = '[message removed]';
    private const int MAX_BYTES = 16_384;

    /** What a server can leave as it is in JSON. */
    private const array JSON_FORMS = [
        0,
        JSON_UNESCAPED_SLASHES,
        JSON_UNESCAPED_UNICODE,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
    ];

    /** Each control character and line separator, as bytes: the text can be invalid UTF-8. */
    private const string BREAK = '/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]|\xE2\x80[\xA8\xA9]/';

    // The lookaheads leave the bracket of a mark to the last part, which replaces the mark.
    private const string CREDENTIAL = '/permit_key_[A-Za-z0-9_-]+'
        . '|(authorization["\']?\s*[:=]\s*[\["\']*(?!REDACTED\]))'
        . '(?:(?:bearer|basic|token|api-?key)\s+)?[^\s"\',;]+'
        . '|(\bbearer\s+)(?:(?:bearer|basic)\s+)?(?!\[REDACTED\])[^\s"\',;]+/iu';

    /** Holds an array<array-key, string>: the mark for each form of each secret. */
    private \SensitiveParameterValue $forms;

    /** @param array<array-key, string> $forms */
    private function __construct(#[\SensitiveParameter] array $forms)
    {
        $this->forms = new \SensitiveParameterValue($forms);
    }

    /** A short key is a placeholder such as "test", which is also a part of other words. */
    public static function of(#[\SensitiveParameter] string $apiKey): self
    {
        return new self(self::formsOf(self::isLongEnough($apiKey) ? [$apiKey] : []));
    }

    /**
     * Returns a redactor that also removes the secrets of one call, however short they are.
     *
     * @param list<string> $secrets
     */
    public function with(#[\SensitiveParameter] array $secrets): self
    {
        return new self($this->forms() + self::formsOf($secrets));
    }

    /** Returns whether a text has 8 characters, and so is no ordinary word or number. */
    public static function isLongEnough(#[\SensitiveParameter] string $secret): bool
    {
        return preg_match('/\A.{8}/su', $secret) !== 0;
    }

    /** Returns the text on one line, without credentials, and at most 1,024 characters long. */
    public function clean(#[\SensitiveParameter] string $text): string
    {
        // One line comes first, so that a line break inside a secret can't hide it. The cut comes
        // after the secrets, so that it leaves no part of one.
        $line = self::oneLine($text);
        if ($line === null) {
            return self::FAILED;
        }
        $line = substr(strtr($line, $this->forms()), 0, self::MAX_BYTES);
        $line = json_decode((string) json_encode($line, JSON_INVALID_UTF8_SUBSTITUTE));
        $line = \is_string($line)
            ? preg_replace(self::CREDENTIAL, '$1$2' . self::HIDDEN, $line)
            : null;
        if (
            $line === null
            || preg_match('/\A(.{0,1021})(.{0,3})(.*)\z/su', trim($line, ' '), $part) !== 1
        ) {
            return self::FAILED;
        }

        return $part[1] . ($part[3] === '' ? $part[2] : '...');
    }

    /**
     * @param list<string> $secrets
     * @return array<array-key, string> The mark for each form of each secret
     */
    private static function formsOf(#[\SensitiveParameter] array $secrets): array
    {
        $forms = [];
        foreach ($secrets as $secret) {
            array_push($forms, $secret, rawurlencode($secret));
            foreach (self::JSON_FORMS as $flags) {
                $json = (string) json_encode($secret, $flags | JSON_INVALID_UTF8_SUBSTITUTE);
                $forms[] = substr($json, 1, -1);
            }
        }
        $marks = [];
        foreach ($forms as $form) {
            // The texts to clean are on one line too.
            $form = self::oneLine($form) ?? $form;
            if (trim($form, ' ') !== '') {
                $marks[$form] = self::HIDDEN;
            }
        }

        return $marks;
    }

    private static function oneLine(#[\SensitiveParameter] string $text): ?string
    {
        return preg_replace(self::BREAK, ' ', $text);
    }

    /** @return array<array-key, string> */
    private function forms(): array
    {
        /** @var array<array-key, string> */
        return $this->forms->getValue();
    }
}
