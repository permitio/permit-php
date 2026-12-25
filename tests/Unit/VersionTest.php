<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Internal\Version;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class VersionTest extends TestCase
{
    #[Test]
    public function isTheNumberOfARelease(): void
    {
        self::assertMatchesRegularExpression('/\A\d+\.\d+\.\d+\z/', Version::NUMBER);
    }
}
