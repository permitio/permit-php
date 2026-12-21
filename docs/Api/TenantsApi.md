# `OpenAPI\Client\Api\TenantsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**createTenant()**](#createtenant) | **POST** /v2/facts/{proj_id}/{env_id}/tenants | Create Tenant |
| [**deleteTenant()**](#deletetenant) | **DELETE** /v2/facts/{proj_id}/{env_id}/tenants/{tenant_id} | Delete Tenant |
| [**deleteTenantUser()**](#deletetenantuser) | **DELETE** /v2/facts/{proj_id}/{env_id}/tenants/{tenant_id}/users/{user_id} | Delete Tenant User |
| [**getTenant()**](#gettenant) | **GET** /v2/facts/{proj_id}/{env_id}/tenants/{tenant_id} | Get Tenant |
| [**listTenantUsers()**](#listtenantusers) | **GET** /v2/facts/{proj_id}/{env_id}/tenants/{tenant_id}/users | List Tenant Users |
| [**listTenants()**](#listtenants) | **GET** /v2/facts/{proj_id}/{env_id}/tenants | List Tenants |
| [**updateTenant()**](#updatetenant) | **PATCH** /v2/facts/{proj_id}/{env_id}/tenants/{tenant_id} | Update Tenant |


## `createTenant()`

```text
createTenant($proj_id, $env_id, $tenant_create): \OpenAPI\Client\Model\TenantRead
```

Create Tenant

Creates a new tenant inside the Permit.io system.  If the tenant is already created: will return 200 instead of 201, and will return the existing tenant object in the response body.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\TenantsApi($http, $config);
$result = $apiInstance->createTenant($proj_id, $env_id, $tenant_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **tenant_create** | [**\OpenAPI\Client\Model\TenantCreate**](../Model/TenantCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\TenantRead**](../Model/TenantRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapitenantsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteTenant()`

```text
deleteTenant($proj_id, $env_id, $tenant_id)
```

Delete Tenant

Deletes the tenant and all its related data.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\TenantsApi($http, $config);
$apiInstance->deleteTenant($proj_id, $env_id, $tenant_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **tenant_id** | **string**| Either the unique id of the tenant, or the URL-friendly key of the tenant (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapitenantsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteTenantUser()`

```text
deleteTenantUser($proj_id, $env_id, $tenant_id, $user_id)
```

Delete Tenant User

Deletes a user under a tenant.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\TenantsApi($http, $config);
$apiInstance->deleteTenantUser($proj_id, $env_id, $tenant_id, $user_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **tenant_id** | **string**| Either the unique id of the tenant, or the URL-friendly key of the tenant (i.e: the \&quot;slug\&quot;). | |
| **user_id** | **string**| Either the unique id of the user, or the URL-friendly key of the user (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapitenantsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getTenant()`

```text
getTenant($proj_id, $env_id, $tenant_id): \OpenAPI\Client\Model\TenantRead
```

Get Tenant

Gets a tenant, if such tenant exists. Otherwise returns 404.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\TenantsApi($http, $config);
$result = $apiInstance->getTenant($proj_id, $env_id, $tenant_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **tenant_id** | **string**| Either the unique id of the tenant, or the URL-friendly key of the tenant (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\TenantRead**](../Model/TenantRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapitenantsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listTenantUsers()`

```text
listTenantUsers($proj_id, $tenant_id, $env_id, $search, $page, $per_page): \OpenAPI\Client\Model\PaginatedResultUserRead
```

List Tenant Users

### Example

```php
$apiInstance = new OpenAPI\Client\Api\TenantsApi($http, $config);
$result = $apiInstance->listTenantUsers($proj_id, $tenant_id, $env_id, $search, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **tenant_id** | **string**| Either the unique id of the tenant, or the URL-friendly key of the tenant (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **search** | **string**| Text search for the email field | [optional] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\PaginatedResultUserRead**](../Model/PaginatedResultUserRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapitenantsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listTenants()`

```text
listTenants($proj_id, $env_id, $search, $page, $per_page): \OpenAPI\Client\Model\TenantRead[]
```

List Tenants

Lists all the tenants defined within an environment.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\TenantsApi($http, $config);
$result = $apiInstance->listTenants($proj_id, $env_id, $search, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **search** | **string**| Text search for the tenant name or key | [optional] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\TenantRead[]**](../Model/TenantRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapitenantsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateTenant()`

```text
updateTenant($proj_id, $env_id, $tenant_id, $tenant_update): \OpenAPI\Client\Model\TenantRead
```

Update Tenant

Partially updates the tenant definition. Fields that will be provided will be completely overwritten.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\TenantsApi($http, $config);
$result = $apiInstance->updateTenant($proj_id, $env_id, $tenant_id, $tenant_update);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **tenant_id** | **string**| Either the unique id of the tenant, or the URL-friendly key of the tenant (i.e: the \&quot;slug\&quot;). | |
| **tenant_update** | [**\OpenAPI\Client\Model\TenantUpdate**](../Model/TenantUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\TenantRead**](../Model/TenantRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapitenantsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
