<?php

declare(strict_types=1);

// Reads the API key of an environment, and works in that environment with it. Set PERMIT_API_KEY to
// an API key of the project shop or of the organization. The environment staging has a user alice.

use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$key = $permit->apiKeys()->getEnvironmentKey('shop', 'staging');
// Only a list of keys leaves the secrets out.
$secret = $key->secret ?? throw new RuntimeException('The reply has no secret.');

// A secret does not print. Keep what reveal() returns out of logs too.
echo "The key of staging: {$secret}\n";

$staging = new Permit($secret->reveal());
echo "staging has the user {$staging->users()->get('alice')->key}\n";

// Output:
// The key of staging: [REDACTED]
// staging has the user alice
