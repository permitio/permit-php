# `OpenAPI\Client\Api\ResourceRolesApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**addParentResourceRole()**](#addparentresourcerole) | **PUT** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/roles/{role_id}/parents/{parent_role_id} | Add Parent Role |
| [**assignPermissionsToResourceRole()**](#assignpermissionstoresourcerole) | **POST** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/roles/{role_id}/permissions | Assign Permissions to Role |
| [**createResourceRole()**](#createresourcerole) | **POST** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/roles | Create Resource Role |
| [**deleteResourceRole()**](#deleteresourcerole) | **DELETE** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/roles/{role_id} | Delete Resource Role |
| [**getResourceRole()**](#getresourcerole) | **GET** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/roles/{role_id} | Get Resource Role |
| [**listResourceRoles()**](#listresourceroles) | **GET** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/roles | List Resource Roles |
| [**removeParentResourceRole()**](#removeparentresourcerole) | **DELETE** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/roles/{role_id}/parents/{parent_role_id} | Remove Parent Role |
| [**removePermissionsFromResourceRole()**](#removepermissionsfromresourcerole) | **DELETE** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/roles/{role_id}/permissions | Remove Permissions from Role |
| [**updateResourceRole()**](#updateresourcerole) | **PATCH** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/roles/{role_id} | Update Resource Role |


## `addParentResourceRole()`

```text
addParentResourceRole($proj_id, $env_id, $resource_id, $role_id, $parent_role_id): \OpenAPI\Client\Model\ResourceRoleRead
```

Add Parent Role

This endpoint is part of the role hierarchy feature.  Makes role with id `role_id` extend the role with id `parent_role_id`. In other words, `role_id` will automatically be assigned any permissions that are granted to `parent_role_id`.  We can say the `role_id` **extends** `parent_role_id` or **inherits** from `parent_role_id`.  If `role_id` is already an ancestor of `parent_role_id`, the request will fail with HTTP 400 to prevent a cycle in the role hierarchy.  Both roles must be defined on the same resource, identified by id `resource_id`.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceRolesApi($http, $config);
$result = $apiInstance->addParentResourceRole(
    $proj_id,
    $env_id,
    $resource_id,
    $role_id,
    $parent_role_id,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |
| **parent_role_id** | **string**| Either the unique id of the parent role, or the URL-friendly key of the parent role (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ResourceRoleRead**](../Model/ResourceRoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourcerolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `assignPermissionsToResourceRole()`

```text
assignPermissionsToResourceRole($proj_id, $env_id, $resource_id, $role_id, $add_role_permissions): \OpenAPI\Client\Model\ResourceRoleRead
```

Assign Permissions to Role

Assign permissions to role.  If some of the permissions specified are already unassigned, will skip them.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceRolesApi($http, $config);
$result = $apiInstance->assignPermissionsToResourceRole(
    $proj_id,
    $env_id,
    $resource_id,
    $role_id,
    $add_role_permissions,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |
| **add_role_permissions** | [**\OpenAPI\Client\Model\AddRolePermissions**](../Model/AddRolePermissions.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ResourceRoleRead**](../Model/ResourceRoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiresourcerolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `createResourceRole()`

```text
createResourceRole($proj_id, $env_id, $resource_id, $resource_role_create): \OpenAPI\Client\Model\ResourceRoleRead
```

Create Resource Role

Creates a new role associated with the resource.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceRolesApi($http, $config);
$result = $apiInstance->createResourceRole($proj_id, $env_id, $resource_id, $resource_role_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **resource_role_create** | [**\OpenAPI\Client\Model\ResourceRoleCreate**](../Model/ResourceRoleCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ResourceRoleRead**](../Model/ResourceRoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiresourcerolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteResourceRole()`

```text
deleteResourceRole($proj_id, $env_id, $resource_id, $role_id)
```

Delete Resource Role

Deletes the role and all its related data. This includes any permissions granted to said role.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceRolesApi($http, $config);
$apiInstance->deleteResourceRole($proj_id, $env_id, $resource_id, $role_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourcerolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getResourceRole()`

```text
getResourceRole($proj_id, $env_id, $resource_id, $role_id): \OpenAPI\Client\Model\ResourceRoleRead
```

Get Resource Role

Gets a single role defined on the resource, if such role exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceRolesApi($http, $config);
$result = $apiInstance->getResourceRole($proj_id, $env_id, $resource_id, $role_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ResourceRoleRead**](../Model/ResourceRoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourcerolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listResourceRoles()`

```text
listResourceRoles($proj_id, $env_id, $resource_id, $page, $per_page): \OpenAPI\Client\Model\ResourceRoleRead[]
```

List Resource Roles

Lists all the roles defined on the resource.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceRolesApi($http, $config);
$result = $apiInstance->listResourceRoles($proj_id, $env_id, $resource_id, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\ResourceRoleRead[]**](../Model/ResourceRoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourcerolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `removeParentResourceRole()`

```text
removeParentResourceRole($proj_id, $env_id, $resource_id, $role_id, $parent_role_id): \OpenAPI\Client\Model\ResourceRoleRead
```

Remove Parent Role

This endpoint is part of the role hierarchy feature.  Removes `parent_role_id` from the list of parent roles of role with id `role_id`. In other words, `role_id` will no longer be automatically assigned permissions that are granted to `parent_role_id`.  We can say the `role_id` **not longer extends** `parent_role_id` or **no longer inherits** from `parent_role_id`.  Both roles must be defined on the same resource, identified by id `resource_id`.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceRolesApi($http, $config);
$result = $apiInstance->removeParentResourceRole(
    $proj_id,
    $env_id,
    $resource_id,
    $role_id,
    $parent_role_id,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |
| **parent_role_id** | **string**| Either the unique id of the parent role, or the URL-friendly key of the parent role (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ResourceRoleRead**](../Model/ResourceRoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourcerolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `removePermissionsFromResourceRole()`

```text
removePermissionsFromResourceRole($proj_id, $env_id, $resource_id, $role_id, $remove_role_permissions): \OpenAPI\Client\Model\ResourceRoleRead
```

Remove Permissions from Role

Remove permissions from role.  If some of the permissions specified are already unassigned, will skip them.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceRolesApi($http, $config);
$result = $apiInstance->removePermissionsFromResourceRole(
    $proj_id,
    $env_id,
    $resource_id,
    $role_id,
    $remove_role_permissions,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |
| **remove_role_permissions** | [**\OpenAPI\Client\Model\RemoveRolePermissions**](../Model/RemoveRolePermissions.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ResourceRoleRead**](../Model/ResourceRoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiresourcerolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateResourceRole()`

```text
updateResourceRole($proj_id, $env_id, $resource_id, $role_id, $resource_role_update): \OpenAPI\Client\Model\ResourceRoleRead
```

Update Resource Role

Partially updates the role defined on a resource. Fields that will be provided will be completely overwritten.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceRolesApi($http, $config);
$result = $apiInstance->updateResourceRole(
    $proj_id,
    $env_id,
    $resource_id,
    $role_id,
    $resource_role_update,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**| Either the unique id of the role, or the URL-friendly key of the role (i.e: the \&quot;slug\&quot;). | |
| **resource_role_update** | [**\OpenAPI\Client\Model\ResourceRoleUpdate**](../Model/ResourceRoleUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ResourceRoleRead**](../Model/ResourceRoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiresourcerolesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
