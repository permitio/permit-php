<?php

declare(strict_types=1);

// Lists the PDPs of an environment, and tells them to read all their data again. Set
// PERMIT_API_KEY to a key with write access to the environment.

use Permit\Model\PdpDataRefreshRequest;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();

foreach ($permit->pdps()->all() as $pdp) {
    echo "Found the PDP {$pdp->name}\n";
}

// This returns at once. The PDPs read their data after that.
$refresh = $permit->pdps()->refresh(new PdpDataRefreshRequest('The staff list changed'));
echo 'Told ', count($refresh->pdpIds), " to refresh\n";

// Output:
// Found the PDP Default PDP config
// Told 1 to refresh
