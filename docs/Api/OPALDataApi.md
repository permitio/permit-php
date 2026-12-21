# `OpenAPI\Client\Api\OPALDataApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**getAllData()**](#getalldata) | **GET** /v2/internal/opal_data/{org_id}/{proj_id}/{env_id} | Get All Data |
| [**getDataForRole()**](#getdataforrole) | **GET** /v2/internal/opal_data/{org_id}/{proj_id}/{env_id}/roles/{role_id} | Get Data For Role |
| [**getDataForSetRule()**](#getdataforsetrule) | **GET** /v2/internal/opal_data/{org_id}/{proj_id}/{env_id}/condition_set_rules/{user_set_id}/{resource_set_id} | Get Data For Set Rule |
| [**getDataForUser()**](#getdataforuser) | **GET** /v2/internal/opal_data/{org_id}/{proj_id}/{env_id}/users/{user_id} | Get Data For User |


## `getAllData()`

```text
getAllData($org_id, $proj_id, $env_id, $__internal_update_cache): \OpenAPI\Client\Model\FullData
```

Get All Data

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OPALDataApi($http, $config);
$result = $apiInstance->getAllData($org_id, $proj_id, $env_id, $__internal_update_cache);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **org_id** | **string**| Either the unique id of the organization, or the URL-friendly key of the organization (i.e: the \&quot;slug\&quot;). | |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **__internal_update_cache** | **bool**|  | [optional] [default to false] |

### Return type

[**\OpenAPI\Client\Model\FullData**](../Model/FullData.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiopaldataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getDataForRole()`

```text
getDataForRole($org_id, $proj_id, $env_id, $role_id): \OpenAPI\Client\Model\RoleData
```

Get Data For Role

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OPALDataApi($http, $config);
$result = $apiInstance->getDataForRole($org_id, $proj_id, $env_id, $role_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **org_id** | **string**| Either the unique id of the organization, or the URL-friendly key of the organization (i.e: the \&quot;slug\&quot;). | |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **role_id** | **string**|  | |

### Return type

[**\OpenAPI\Client\Model\RoleData**](../Model/RoleData.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiopaldataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getDataForSetRule()`

```text
getDataForSetRule($org_id, $proj_id, $env_id, $user_set_id, $resource_set_id): array<string,string[]>
```

Get Data For Set Rule

return permission assignment data between user sets and resource sets (i.e: condition set rules data)

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OPALDataApi($http, $config);
$result = $apiInstance->getDataForSetRule(
    $org_id,
    $proj_id,
    $env_id,
    $user_set_id,
    $resource_set_id,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **org_id** | **string**| Either the unique id of the organization, or the URL-friendly key of the organization (i.e: the \&quot;slug\&quot;). | |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **user_set_id** | **string**|  | |
| **resource_set_id** | **string**|  | |

### Return type

**array<string,string[]>**

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiopaldataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getDataForUser()`

```text
getDataForUser($org_id, $proj_id, $env_id, $user_id): \OpenAPI\Client\Model\UserData
```

Get Data For User

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OPALDataApi($http, $config);
$result = $apiInstance->getDataForUser($org_id, $proj_id, $env_id, $user_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **org_id** | **string**| Either the unique id of the organization, or the URL-friendly key of the organization (i.e: the \&quot;slug\&quot;). | |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **user_id** | **string**|  | |

### Return type

[**\OpenAPI\Client\Model\UserData**](../Model/UserData.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiopaldataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
