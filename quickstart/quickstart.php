<?php

declare(strict_types=1);

use OpenAPI\Client\Permit;

require dirname(__DIR__) . '/vendor/autoload.php';

$token = getenv('PERMIT_API_KEY');
if ($token === false || $token === '') {
    fwrite(STDERR, "Set PERMIT_API_KEY to an environment-scoped key.\n");
    exit(2);
}

try {
    $pdp = getenv('PERMIT_PDP_URL') ?: 'https://cloudpdp.api.permit.io';
    $permit = new Permit($token, $pdp);
    $allowed = $permit->check('alice', 'read', 'document', 'default');
    echo $allowed ? "Allowed\n" : "Denied\n";
    exit($allowed ? 0 : 1);
} catch (Throwable) {
    fwrite(STDERR, "Check failed. Verify the PDP URL and the environment key.\n");
    exit(2);
}
