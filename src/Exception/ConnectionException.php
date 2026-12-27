<?php

declare(strict_types=1);

namespace Permit\Exception;

/**
 * The Permit API or the PDP did not give a complete reply. The message names the address and says
 * what to check. The server can have carried out the request. A call whose client is closed before
 * it has a result ends with this exception too.
 */
class ConnectionException extends PermitException {}
