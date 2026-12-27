<?php

declare(strict_types=1);

namespace Permit\Exception;

/** The call did not finish within its time limit. The server can have carried out the request. */
final class TimeoutException extends ConnectionException {}
