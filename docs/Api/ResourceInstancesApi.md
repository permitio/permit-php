# `OpenAPI\Client\Api\ResourceInstancesApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**createResourceInstance()**](#createresourceinstance) | **POST** /v2/facts/{proj_id}/{env_id}/resource_instances | Create Resource Instance |
| [**deleteResourceInstance()**](#deleteresourceinstance) | **DELETE** /v2/facts/{proj_id}/{env_id}/resource_instances/{instance_id} | Delete Resource Instance |
| [**getResourceInstance()**](#getresourceinstance) | **GET** /v2/facts/{proj_id}/{env_id}/resource_instances/{instance_id} | Get Resource Instance |
| [**listResourceInstances()**](#listresourceinstances) | **GET** /v2/facts/{proj_id}/{env_id}/resource_instances | List Resource Instances |
| [**updateResourceInstance()**](#updateresourceinstance) | **PATCH** /v2/facts/{proj_id}/{env_id}/resource_instances/{instance_id} | Update Resource Instance |


## `createResourceInstance()`

```text
createResourceInstance($proj_id, $env_id, $resource_instance_create): \OpenAPI\Client\Model\ResourceInstanceRead
```

Create Resource Instance

Creates a new instance inside the Permit.io system.  If the instance is already created: will return 200 instead of 201, and will return the existing instance object in the response body.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceInstancesApi($http, $config);
$result = $apiInstance->createResourceInstance($proj_id, $env_id, $resource_instance_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_instance_create** | [**\OpenAPI\Client\Model\ResourceInstanceCreate**](../Model/ResourceInstanceCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ResourceInstanceRead**](../Model/ResourceInstanceRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiresourceinstancesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteResourceInstance()`

```text
deleteResourceInstance($proj_id, $env_id, $instance_id)
```

Delete Resource Instance

Deletes the instance and all its related data.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceInstancesApi($http, $config);
$apiInstance->deleteResourceInstance($proj_id, $env_id, $instance_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **instance_id** | **string**| Either the unique id of the resource instance, or the URL-friendly key of the resource instance (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourceinstancesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getResourceInstance()`

```text
getResourceInstance($proj_id, $env_id, $instance_id): \OpenAPI\Client\Model\ResourceInstanceRead
```

Get Resource Instance

Gets a instance, if such instance exists. Otherwise returns 404.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceInstancesApi($http, $config);
$result = $apiInstance->getResourceInstance($proj_id, $env_id, $instance_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **instance_id** | **string**| Either the unique id of the resource instance, or the URL-friendly key of the resource instance (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ResourceInstanceRead**](../Model/ResourceInstanceRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourceinstancesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listResourceInstances()`

```text
listResourceInstances($proj_id, $env_id, $page, $per_page): \OpenAPI\Client\Model\ResourceInstanceRead[]
```

List Resource Instances

Lists all the resource instances defined within an environment.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceInstancesApi($http, $config);
$result = $apiInstance->listResourceInstances($proj_id, $env_id, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\ResourceInstanceRead[]**](../Model/ResourceInstanceRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourceinstancesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateResourceInstance()`

```text
updateResourceInstance($proj_id, $env_id, $instance_id, $resource_instance_update): \OpenAPI\Client\Model\ResourceInstanceRead
```

Update Resource Instance

Partially updates the instance definition. Fields that will be provided will be completely overwritten.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceInstancesApi($http, $config);
$result = $apiInstance->updateResourceInstance(
    $proj_id,
    $env_id,
    $instance_id,
    $resource_instance_update,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **instance_id** | **string**| Either the unique id of the resource instance, or the URL-friendly key of the resource instance (i.e: the \&quot;slug\&quot;). | |
| **resource_instance_update** | [**\OpenAPI\Client\Model\ResourceInstanceUpdate**](../Model/ResourceInstanceUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ResourceInstanceRead**](../Model/ResourceInstanceRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiresourceinstancesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
