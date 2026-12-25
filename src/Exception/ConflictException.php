<?php

declare(strict_types=1);

namespace Permit\Exception;

/** The object already exists, or the request conflicts with another object (status 409). */
final class ConflictException extends ApiException {}
