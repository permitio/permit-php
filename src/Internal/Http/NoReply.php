<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/** @internal An attempt that ended without a complete reply. The message is not cleaned yet. */
final class NoReply extends \RuntimeException
{
    /**
     * @param bool $maybeSent Whether the server may have got the request
     * @param bool $loginRefused Whether a proxy did not take the user and password, or got none
     * @param bool $closed Whether the client was closed during the call
     */
    public function __construct(
        string $why,
        public readonly bool $timedOut = false,
        public readonly bool $maybeSent = true,
        public readonly bool $loginRefused = false,
        public readonly bool $closed = false,
    ) {
        parent::__construct($why);
    }

    /**
     * Returns the end of a call whose client was closed before it could send.
     *
     * @param bool $maybeSent Whether the server may have got an earlier attempt
     */
    public static function closed(bool $maybeSent): self
    {
        return new self(
            'the client was closed during the call',
            maybeSent: $maybeSent,
            closed: true,
        );
    }

    /**
     * Reads the result of curl.
     *
     * @param bool $sent Whether the request left
     * @param float $left The seconds that the call has left
     */
    public static function ofCurl(
        int $error,
        #[\SensitiveParameter]
        string $why,
        bool $sent,
        float $left,
    ): self {
        $text = match (true) {
            // This text of curl quotes the setting, which can have a password.
            str_starts_with($why, 'Unsupported proxy')
                => 'libcurl cannot use the proxy that https_proxy or all_proxy names',
            // This one names the host. With an "@" and a slash in it, that is a part of a password.
            $error === CURLE_COULDNT_RESOLVE_PROXY
                => 'libcurl cannot find the host of the proxy that https_proxy or all_proxy names',
            // The transport stopped curl from sending the request a second time.
            $error === CURLE_ABORTED_BY_CALLBACK => 'the open connection was lost',
            $why === '' => (string) curl_strerror($error),
            default => $why,
        };
        // curl has the same number for a connection that the system gives up before the deadline.
        $timedOut = $error === CURLE_OPERATION_TIMEDOUT && ($sent || $left < 1.0);

        return new self($text, $timedOut, maybeSent: $sent);
    }
}
