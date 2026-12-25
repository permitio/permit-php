<?php

declare(strict_types=1);

// Lets the Permit proxy call a service with its token, for users who may read a document, and
// deletes the proxy config again. The environment has the resource document with the action read.
// Set PERMIT_API_KEY, and REPORTS_TOKEN to the token of the service.

use Permit\Model\MappingRule;
use Permit\Model\MappingRuleHttpMethod;
use Permit\Model\ProxyConfigCreate;
use Permit\Permit;
use Permit\ProxyConfigSecret;

require __DIR__ . '/../vendor/autoload.php';

$token = getenv('REPORTS_TOKEN');
if ($token === false) {
    throw new RuntimeException('Set REPORTS_TOKEN.');
}
$permit = new Permit();
$url = 'https://reports.example.com/documents';
$rule = new MappingRule(MappingRuleHttpMethod::Get, $url, 'document', action: 'read');

// The secret says how the proxy sends it. For a user and a password, use basic().
$reports = $permit->proxyConfigs()->create(new ProxyConfigCreate(
    'reports',
    'Reports',
    mappingRules: [$rule],
    secret: ProxyConfigSecret::bearer($token),
));

try {
    echo "{$reports->name} sends a {$reports->authMechanism} token\n";
    foreach ($reports->mappingRules as $mapped) {
        echo "{$mapped->url} needs {$mapped->action} on {$mapped->resource}\n";
    }
} finally {
    $permit->proxyConfigs()->delete('reports');
}

// Output:
// Reports sends a Bearer token
// https://reports.example.com/documents needs read on document
