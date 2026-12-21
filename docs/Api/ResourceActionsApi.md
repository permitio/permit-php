# `OpenAPI\Client\Api\ResourceActionsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**createResourceAction()**](#createresourceaction) | **POST** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/actions | Create Resource Action |
| [**deleteResourceAction()**](#deleteresourceaction) | **DELETE** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/actions/{action_id} | Delete Resource Action |
| [**getResourceAction()**](#getresourceaction) | **GET** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/actions/{action_id} | Get Resource Action |
| [**listResourceActions()**](#listresourceactions) | **GET** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/actions | List Resource Actions |
| [**updateResourceAction()**](#updateresourceaction) | **PATCH** /v2/schema/{proj_id}/{env_id}/resources/{resource_id}/actions/{action_id} | Update Resource Action |


## `createResourceAction()`

```text
createResourceAction($proj_id, $env_id, $resource_id, $resource_action_create): \OpenAPI\Client\Model\ResourceActionRead
```

Create Resource Action

Creates a new action that can affect the resource.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceActionsApi($http, $config);
$result = $apiInstance->createResourceAction(
    $proj_id,
    $env_id,
    $resource_id,
    $resource_action_create,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **resource_action_create** | [**\OpenAPI\Client\Model\ResourceActionCreate**](../Model/ResourceActionCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ResourceActionRead**](../Model/ResourceActionRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiresourceactionsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteResourceAction()`

```text
deleteResourceAction($proj_id, $env_id, $resource_id, $action_id)
```

Delete Resource Action

Deletes the action and all its related data. This includes any permissions granted to perform the action.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceActionsApi($http, $config);
$apiInstance->deleteResourceAction($proj_id, $env_id, $resource_id, $action_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **action_id** | **string**| Either the unique id of the action, or the URL-friendly key of the action (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourceactionsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getResourceAction()`

```text
getResourceAction($proj_id, $env_id, $resource_id, $action_id): \OpenAPI\Client\Model\ResourceActionRead
```

Get Resource Action

Gets a single action defined on the resource, if such action exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceActionsApi($http, $config);
$result = $apiInstance->getResourceAction($proj_id, $env_id, $resource_id, $action_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **action_id** | **string**| Either the unique id of the action, or the URL-friendly key of the action (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ResourceActionRead**](../Model/ResourceActionRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourceactionsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listResourceActions()`

```text
listResourceActions($proj_id, $env_id, $resource_id, $page, $per_page): \OpenAPI\Client\Model\ResourceActionRead[]
```

List Resource Actions

Lists all the actions defined on the resource.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceActionsApi($http, $config);
$result = $apiInstance->listResourceActions($proj_id, $env_id, $resource_id, $page, $per_page);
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

[**\OpenAPI\Client\Model\ResourceActionRead[]**](../Model/ResourceActionRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiresourceactionsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateResourceAction()`

```text
updateResourceAction($proj_id, $env_id, $resource_id, $action_id, $resource_action_update): \OpenAPI\Client\Model\ResourceActionRead
```

Update Resource Action

Partially updates the action defined on a resource. Fields that will be provided will be completely overwritten.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ResourceActionsApi($http, $config);
$result = $apiInstance->updateResourceAction(
    $proj_id,
    $env_id,
    $resource_id,
    $action_id,
    $resource_action_update,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**| Either the unique id of the resource, or the URL-friendly key of the resource (i.e: the \&quot;slug\&quot;). | |
| **action_id** | **string**| Either the unique id of the action, or the URL-friendly key of the action (i.e: the \&quot;slug\&quot;). | |
| **resource_action_update** | [**\OpenAPI\Client\Model\ResourceActionUpdate**](../Model/ResourceActionUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ResourceActionRead**](../Model/ResourceActionRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiresourceactionsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
