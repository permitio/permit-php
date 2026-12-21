# `OpenAPI\Client\Api\RolesApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**addParentRole()**](#addparentrole) | **PUT** /v2/schema/{proj_id}/{env_id}/roles/{role_id}/parents/{parent_role_id} | Add Parent Role |
| [**assignPermissionsToRole()**](#assignpermissionstorole) | **POST** /v2/schema/{proj_id}/{env_id}/roles/{role_id}/permissions | Assign Permissions To Role |
| [**createRole()**](#createrole) | **POST** /v2/schema/{proj_id}/{env_id}/roles | Create Role |
| [**deleteRole()**](#deleterole) | **DELETE** /v2/schema/{proj_id}/{env_id}/roles/{role_id} | Delete Role |
| [**getRole()**](#getrole) | **GET** /v2/schema/{proj_id}/{env_id}/roles/{role_id} | Get Role |
| [**listRoles()**](#listroles) | **GET** /v2/schema/{proj_id}/{env_id}/roles | List Roles |
| [**removeParentRole()**](#removeparentrole) | **DELETE** /v2/schema/{proj_id}/{env_id}/roles/{role_id}/parents/{parent_role_id} | Remove Parent Role |
| [**removePermissionsFromRole()**](#removepermissionsfromrole) | **DELETE** /v2/schema/{proj_id}/{env_id}/roles/{role_id}/permissions | Remove Permissions From Role |
| [**updateRole()**](#updaterole) | **PATCH** /v2/schema/{proj_id}/{env_id}/roles/{role_id} | Update Role |


## `addParentRole()`

```text
addParentRole($proj_id, $env_id, $role_id, $parent_role_id): \OpenAPI\Client\Model\RoleRead
```

Add Parent Role

This endpoint is part of the role hierarchy feature.  Makes role with id `role_id` extend the role with id `parent_role_id`. In other words, `role_id` will automatically be assigned any permissions that are granted to `parent_role_id`.  We can say the `role_id` **extends** `parent_role_id` or **inherits** from `parent_role_id`.  If `role_id` is already an ancestor of `parent_role_id`, the request will fail with HTTP 400 to prevent a cycle in the role hierarchy.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RolesApi($http, $config);
$result = $apiInstance->addParentRole($proj_id, $env_id, $role_id, $parent_role_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |
| **parent_role_id** | **string**| Either the unique id of the parent role, or the URL-friendly key of the parent role (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\RoleRead**](../Model/RoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapirolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `assignPermissionsToRole()`

```text
assignPermissionsToRole($proj_id, $env_id, $role_id, $add_role_permissions): \OpenAPI\Client\Model\RoleRead
```

Assign Permissions To Role

Assign permissions to role.  If some of the permissions specified are already unassigned, will skip them.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RolesApi($http, $config);
$result = $apiInstance->assignPermissionsToRole($proj_id, $env_id, $role_id, $add_role_permissions);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |
| **add_role_permissions** | [**\OpenAPI\Client\Model\AddRolePermissions**](../Model/AddRolePermissions.md)|  | |

### Return type

[**\OpenAPI\Client\Model\RoleRead**](../Model/RoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapirolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `createRole()`

```text
createRole($proj_id, $env_id, $role_create): \OpenAPI\Client\Model\RoleRead
```

Create Role

Creates a new tenant role.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RolesApi($http, $config);
$result = $apiInstance->createRole($proj_id, $env_id, $role_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **role_create** | [**\OpenAPI\Client\Model\RoleCreate**](../Model/RoleCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\RoleRead**](../Model/RoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapirolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteRole()`

```text
deleteRole($proj_id, $env_id, $role_id)
```

Delete Role

Deletes a tenant role and all its related data. This includes any permissions granted to said role.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RolesApi($http, $config);
$apiInstance->deleteRole($proj_id, $env_id, $role_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapirolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getRole()`

```text
getRole($proj_id, $env_id, $role_id): \OpenAPI\Client\Model\RoleRead
```

Get Role

Gets a single tenant role, if such role exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RolesApi($http, $config);
$result = $apiInstance->getRole($proj_id, $env_id, $role_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\RoleRead**](../Model/RoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapirolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listRoles()`

```text
listRoles($proj_id, $env_id, $page, $per_page): \OpenAPI\Client\Model\RoleRead[]
```

List Roles

Lists all tenant roles.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RolesApi($http, $config);
$result = $apiInstance->listRoles($proj_id, $env_id, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\RoleRead[]**](../Model/RoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapirolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `removeParentRole()`

```text
removeParentRole($proj_id, $env_id, $role_id, $parent_role_id): \OpenAPI\Client\Model\RoleRead
```

Remove Parent Role

This endpoint is part of the role hierarchy feature.  Removes `parent_role_id` from the list of parent roles of role with id `role_id`. In other words, `role_id` will no longer be automatically assigned permissions that are granted to `parent_role_id`.  We can say the `role_id` **not longer extends** `parent_role_id` or **no longer inherits** from `parent_role_id`.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RolesApi($http, $config);
$result = $apiInstance->removeParentRole($proj_id, $env_id, $role_id, $parent_role_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |
| **parent_role_id** | **string**| Either the unique id of the parent role, or the URL-friendly key of the parent role (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\RoleRead**](../Model/RoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapirolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `removePermissionsFromRole()`

```text
removePermissionsFromRole($proj_id, $env_id, $role_id, $remove_role_permissions): \OpenAPI\Client\Model\RoleRead
```

Remove Permissions From Role

Remove permissions from role.  If some of the permissions specified are already unassigned, will skip them.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RolesApi($http, $config);
$result = $apiInstance->removePermissionsFromRole(
    $proj_id,
    $env_id,
    $role_id,
    $remove_role_permissions,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |
| **remove_role_permissions** | [**\OpenAPI\Client\Model\RemoveRolePermissions**](../Model/RemoveRolePermissions.md)|  | |

### Return type

[**\OpenAPI\Client\Model\RoleRead**](../Model/RoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapirolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateRole()`

```text
updateRole($proj_id, $env_id, $role_id, $role_update): \OpenAPI\Client\Model\RoleRead
```

Update Role

Partially updates a tenant role. Fields that will be provided will be completely overwritten.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\RolesApi($http, $config);
$result = $apiInstance->updateRole($proj_id, $env_id, $role_id, $role_update);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |
| **role_update** | [**\OpenAPI\Client\Model\RoleUpdate**](../Model/RoleUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\RoleRead**](../Model/RoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapirolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
