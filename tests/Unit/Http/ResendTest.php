<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\Internal\Http\NoReply;
use Permit\Internal\Http\Resend;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** SenderTest has the cases with a reply. */
final class ResendTest extends TestCase
{
    #[Test]
    public function sendsNothingAgainAfterTheTimeLimit(): void
    {
        foreach (Resend::cases() as $resend) {
            self::assertFalse($resend->allows(new NoReply('no time', timedOut: true), false));
            self::assertFalse($resend->allows(new NoReply('no time', timedOut: true), true));
        }
    }

    #[Test]
    public function needsNoRequestThatWasSent(): void
    {
        $result = new NoReply('not connected', maybeSent: false);

        self::assertTrue(Resend::IfFailed->allows($result, false));
        self::assertTrue(Resend::IfFailedOrConflict->allows($result, false));
        self::assertFalse(Resend::IfRefused->allows($result, false));
        self::assertFalse(Resend::Never->allows($result, false));
    }
}
