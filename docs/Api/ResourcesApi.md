# `OpenAPI\Client\Api\ResourcesApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**createResource()**](#createresource) | **POST** /v2/schema/{proj_id}/{env_id}/resources | Create Resource |
| [**deleteResource()**](#deleteresource) | **DELETE** /v2/schema/{proj_id}/{env_id}/resources/{resource_id} | Delete Resource |
| [**getResource()**](#getresource) | **GET** /v2/schema/{proj_id}/{env_id}/resources/{resource_id} | Get Resource |
| [**listResources()**](#listresources) | **GET** /v2/schema/{proj_id}/{env_id}/resources | List Resources |
| [**replaceResource()**](#replaceresource) | **PUT** /v2/schema/{proj_id}/{env_id}/resources/{resource_id} | Replace Resource |
| [**updateResource()**](#updateresource) | **PATCH** /v2/schema/{proj_id}/{env_id}/resources/{resource_id} | Update Resource |


## `createResource()`

```text
createResource($proj_id, $env_id, $resource_create): \OpenAPI\Client\Model\ResourceRead
```

Create Resource

Creates a new resource (a type of object you may protect with permissions).

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourcesApi($http, $config);
$result = $apiInstance->createResource($proj_id, $env_id, $resource_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_create** | [**\OpenAPI\Client\Model\ResourceCreate**](../Model/ResourceCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ResourceRead**](../Model/ResourceRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiresourcesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteResource()`

```text
deleteResource($proj_id, $env_id, $resource_id)
```

Delete Resource

Deletes the resource and all its related data.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourcesApi($http, $config);
$apiInstance->deleteResource($proj_id, $env_id, $resource_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourcesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getResource()`

```text
getResource($proj_id, $env_id, $resource_id): \OpenAPI\Client\Model\ResourceRead
```

Get Resource

Gets a single resource, if such resource exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourcesApi($http, $config);
$result = $apiInstance->getResource($proj_id, $env_id, $resource_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ResourceRead**](../Model/ResourceRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourcesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listResources()`

```text
listResources($proj_id, $env_id, $include_built_in, $page, $per_page): \OpenAPI\Client\Model\ResourceRead[]
```

List Resources

Lists all the resources defined in your schema.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourcesApi($http, $config);
$result = $apiInstance->listResources($proj_id, $env_id, $include_built_in, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **include_built_in** | **bool**| Whether to include or exclude built-in resources, default is False | [optional] [default to false] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\ResourceRead[]**](../Model/ResourceRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourcesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `replaceResource()`

```text
replaceResource($proj_id, $env_id, $resource_id, $resource_replace): \OpenAPI\Client\Model\ResourceRead
```

Replace Resource

Completely replaces the resource definition.  - If the resource key is changed, all role and permissions assignments for the the resource will be revoked. - If the resource key is unchanged, but some actions are removed or renamed from the resource definition, role and permissions assignments for these actions will be revoked.  TODO: we need to decide if we are auto-revoking, or if we are rejecting the PUT completely while there are permissions that can be affected.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourcesApi($http, $config);
$result = $apiInstance->replaceResource($proj_id, $env_id, $resource_id, $resource_replace);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **resource_replace** | [**\OpenAPI\Client\Model\ResourceReplace**](../Model/ResourceReplace.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ResourceRead**](../Model/ResourceRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiresourcesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateResource()`

```text
updateResource($proj_id, $env_id, $resource_id, $resource_update): \OpenAPI\Client\Model\ResourceRead
```

Update Resource

Partially updates the resource definition. Fields that will be provided will be completely overwritten.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourcesApi($http, $config);
$result = $apiInstance->updateResource($proj_id, $env_id, $resource_id, $resource_update);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **resource_update** | [**\OpenAPI\Client\Model\ResourceUpdate**](../Model/ResourceUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ResourceRead**](../Model/ResourceRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiresourcesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
