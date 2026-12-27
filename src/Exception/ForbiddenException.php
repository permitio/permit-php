<?php

declare(strict_types=1);

namespace Permit\Exception;

/** The API key does not allow the operation (status 403). */
final class ForbiddenException extends ApiException {}
