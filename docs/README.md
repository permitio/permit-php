# Management API reference

Create a separate configuration for management calls and for permission checks.
The [permission example](../README.md#check-a-permission) targets the policy decision
point (PDP). Management operations use the Permit API.

## Configure the client

After installing the SDK, create a client once for each environment. The method
examples use `$http`, `$publicConfig` and `$config` from this setup. Pass application
values for the named variables in each method call.

```php
<?php

use GuzzleHttp\Client;
use OpenAPI\Client\Configuration;

require __DIR__ . '/vendor/autoload.php';

$http = new Client(['connect_timeout' => 2, 'timeout' => 5, 'allow_redirects' => false]);
$publicConfig = (new Configuration())->setHost('https://api.permit.io');
$token = getenv('PERMIT_API_KEY');
if ($token === false || trim($token) === '') {
    throw new RuntimeException('Set PERMIT_API_KEY in the server environment.');
}
$config = (clone $publicConfig)->setAccessToken($token);
```

### HTTPBearer

Pass `$config` to authenticated methods. The generated client adds the bearer prefix.
Use `$publicConfig` for calls that do not require this header. Keep host selection in
trusted application configuration. Handle API errors in the caller and avoid logging
response bodies, raw exceptions or credentials.

## Endpoints

Each class lists its paths, parameters, result models and usage examples.

- [APIKeysApi](Api/APIKeysApi.md)
- [AuditElementsDataApi](Api/AuditElementsDataApi.md)
- [AuditLogsApi](Api/AuditLogsApi.md)
- [AuthenticationApi](Api/AuthenticationApi.md)
- [ConditionSetRulesApi](Api/ConditionSetRulesApi.md)
- [ConditionSetsApi](Api/ConditionSetsApi.md)
- [DecisionLogsApi](Api/DecisionLogsApi.md)
- [DecisionLogsIngressApi](Api/DecisionLogsIngressApi.md)
- [DefaultApi](Api/DefaultApi.md)
- [ElementsConfigsApi](Api/ElementsConfigsApi.md)
- [EnvironmentsApi](Api/EnvironmentsApi.md)
- [InstructionsApi](Api/InstructionsApi.md)
- [MembersApi](Api/MembersApi.md)
- [OPALDataApi](Api/OPALDataApi.md)
- [OrganizationsApi](Api/OrganizationsApi.md)
- [PolicyApi](Api/PolicyApi.md)
- [PolicyDecisionPointsApi](Api/PolicyDecisionPointsApi.md)
- [PolicyGitRepositoriesApi](Api/PolicyGitRepositoriesApi.md)
- [ProjectsApi](Api/ProjectsApi.md)
- [ResourceActionsApi](Api/ResourceActionsApi.md)
- [ResourceAttributesApi](Api/ResourceAttributesApi.md)
- [ResourceInstancesApi](Api/ResourceInstancesApi.md)
- [ResourceRolesApi](Api/ResourceRolesApi.md)
- [ResourcesApi](Api/ResourcesApi.md)
- [RoleAssignmentsApi](Api/RoleAssignmentsApi.md)
- [RolesApi](Api/RolesApi.md)
- [TenantsApi](Api/TenantsApi.md)
- [UserAttributesApi](Api/UserAttributesApi.md)
- [UsersApi](Api/UsersApi.md)
- [UsersElementsDataApi](Api/UsersElementsDataApi.md)

## Models

See [management models](Model/) for the properties of requests and responses.
The [PDP models](../lib/Model/PDP/) describe authorization requests and results.
