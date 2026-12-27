<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Prints what the results of the HTTP tests depend on. */
final class PlatformTest extends TestCase
{
    #[Test]
    public function namesTheVersions(): void
    {
        $curl = curl_version();
        self::assertIsArray($curl);
        self::assertIsInt($curl['features']);
        self::assertIsString($curl['version']);
        self::assertIsString($curl['ssl_version']);

        fprintf(
            STDERR,
            "PHP %s, libcurl %s, %s, name lookups %s the time limit, a read is sent again %s\n",
            PHP_VERSION,
            $curl['version'],
            $curl['ssl_version'],
            ($curl['features'] & CURL_VERSION_ASYNCHDNS) !== 0 ? 'end at' : 'can pass',
            \defined('CURLOPT_PREREQFUNCTION') ? 'only by the SDK' : 'by libcurl too',
        );
    }
}
