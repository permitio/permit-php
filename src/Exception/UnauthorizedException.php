<?php

declare(strict_types=1);

namespace Permit\Exception;

/**
 * The server did not accept the credential of the call (status 401). This is the API key, or in
 * {@see \Permit\Service\ElementsService} the token of the logged-in user. In
 * {@see \Permit\Service\AccessRequestsService} it can also mean that the user or the tenant of the
 * call does not exist, or that the user is not in the tenant.
 */
final class UnauthorizedException extends ApiException {}
