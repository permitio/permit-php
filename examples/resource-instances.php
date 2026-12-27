<?php

declare(strict_types=1);

// Saves one document of a tenant with an attribute, changes the attribute, and deletes the
// document. The environment has the resource document and the tenant engineering. Set
// PERMIT_API_KEY.

use Permit\Exception\NotFoundException;
use Permit\Model\ResourceInstanceCreate;
use Permit\Model\ResourceInstanceUpdate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$instances = $permit->resourceInstances();

$report = $instances->create(
    new ResourceInstanceCreate('report-9', 'document', 'engineering', ['confidential' => true]),
);
echo $report->key, ' has ', json_encode($report->attributes), "\n";

// The new attributes replace all old ones.
$report = $instances->update(
    'document:report-9',
    new ResourceInstanceUpdate(['confidential' => false]),
);
echo $report->key, ' has ', json_encode($report->attributes), "\n";

$instances->delete('document:report-9');
try {
    $instances->get('document:report-9');
} catch (NotFoundException) {
    echo "There is no report-9 any more\n";
}

// Output:
// report-9 has {"confidential":true}
// report-9 has {"confidential":false}
// There is no report-9 any more
