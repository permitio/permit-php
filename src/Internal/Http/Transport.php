<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/** @internal The connections to one server. */
interface Transport
{
    /**
     * Sends one request once.
     *
     * @throws NoReply If no complete reply came
     */
    public function send(#[\SensitiveParameter] Request $request, Deadline $deadline): Reply;

    /** Ends the connections. A later send() throws a \LogicException. */
    public function close(): void;
}
