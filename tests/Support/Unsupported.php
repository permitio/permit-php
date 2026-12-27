<?php

declare(strict_types=1);

namespace Permit\Tests\Support;

/** The SDK has no way to send what a wire case sends. The message is the reason in short. */
final class Unsupported extends \RuntimeException {}
