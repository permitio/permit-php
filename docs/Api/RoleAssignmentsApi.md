# `OpenAPI\Client\Api\RoleAssignmentsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**assignRole()**](#assignrole) | **POST** /v2/facts/{proj_id}/{env_id}/role_assignments | Assign Role |
| [**listRoleAssignments()**](#listroleassignments) | **GET** /v2/facts/{proj_id}/{env_id}/role_assignments | List Role Assignments |
| [**unassignRole()**](#unassignrole) | **DELETE** /v2/facts/{proj_id}/{env_id}/role_assignments | Unassign Role |


## `assignRole()`

```text
assignRole($proj_id, $env_id, $role_assignment_create): \OpenAPI\Client\Model\RoleAssignmentRead
```

Assign Role

Assigns a role to a user within a tenant.  The tenant defines the scope of the assignment. In other words, the role is effective only within the tenant.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RoleAssignmentsApi($http, $config);
$result = $apiInstance->assignRole($proj_id, $env_id, $role_assignment_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **role_assignment_create** | [**\OpenAPI\Client\Model\RoleAssignmentCreate**](../Model/RoleAssignmentCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\RoleAssignmentRead**](../Model/RoleAssignmentRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiroleassignmentsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listRoleAssignments()`

```text
listRoleAssignments($proj_id, $env_id, $user, $role, $tenant, $page, $per_page): \OpenAPI\Client\Model\RoleAssignmentRead[]
```

List Role Assignments

Lists the role assignments defined within an environment.  - If the `user` filter is present, will only return the role assignments of that user. - If the `tenant` filter is present, will only return the role assignments in that tenant. - If the `role` filter is present, will only return role assignments that are granting that role.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RoleAssignmentsApi($http, $config);
$result = $apiInstance->listRoleAssignments(
    $proj_id,
    $env_id,
    $user,
    $role,
    $tenant,
    $page,
    $per_page,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **user** | **string**| optional user filter, will only return role assignments granted to this user. | [optional] |
| **role** | **string**| optional role filter, will only return role assignments granting this role. | [optional] |
| **tenant** | **string**| optional tenant filter, will only return role assignments granted in that tenant. | [optional] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\RoleAssignmentRead[]**](../Model/RoleAssignmentRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiroleassignmentsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `unassignRole()`

```text
unassignRole($proj_id, $env_id, $role_assignment_remove)
```

Unassign Role

Unassigns a user role within a tenant.  The tenant defines the scope of the assignment. In other words, the role is effective only within the tenant.  If the role is not actually assigned, will return 404.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RoleAssignmentsApi($http, $config);
$apiInstance->unassignRole($proj_id, $env_id, $role_assignment_remove);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **role_assignment_remove** | [**\OpenAPI\Client\Model\RoleAssignmentRemove**](../Model/RoleAssignmentRemove.md)|  | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiroleassignmentsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
