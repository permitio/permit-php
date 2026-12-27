<?php

declare(strict_types=1);

namespace Permit\Exception;

/** The Permit API or the PDP failed (status 500 to 599). */
final class ServerException extends ApiException {}
