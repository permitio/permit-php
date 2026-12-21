# `OpenAPI\Client\Api\ConditionSetsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**createConditionSet()**](#createconditionset) | **POST** /v2/schema/{proj_id}/{env_id}/condition_sets | Create Condition Set |
| [**deleteConditionSet()**](#deleteconditionset) | **DELETE** /v2/schema/{proj_id}/{env_id}/condition_sets/{condition_set_id} | Delete Condition Set |
| [**getConditionSet()**](#getconditionset) | **GET** /v2/schema/{proj_id}/{env_id}/condition_sets/{condition_set_id} | Get Condition Set |
| [**listConditionSets()**](#listconditionsets) | **GET** /v2/schema/{proj_id}/{env_id}/condition_sets | List Condition Sets |
| [**updateConditionSet()**](#updateconditionset) | **PATCH** /v2/schema/{proj_id}/{env_id}/condition_sets/{condition_set_id} | Update Condition Set |


## `createConditionSet()`

```text
createConditionSet($proj_id, $env_id, $condition_set_create): \OpenAPI\Client\Model\ConditionSetRead
```

Create Condition Set

Creates a new condition set (can be either a user set or a resource set).

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ConditionSetsApi($http, $config);
$result = $apiInstance->createConditionSet($proj_id, $env_id, $condition_set_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **condition_set_create** | [**\OpenAPI\Client\Model\ConditionSetCreate**](../Model/ConditionSetCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ConditionSetRead**](../Model/ConditionSetRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiconditionsetsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteConditionSet()`

```text
deleteConditionSet($proj_id, $env_id, $condition_set_id)
```

Delete Condition Set

Deletes a condition set and all its related data. This includes any permissions granted to said condition set (i.e: any matching condition set rules).

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ConditionSetsApi($http, $config);
$apiInstance->deleteConditionSet($proj_id, $env_id, $condition_set_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **condition_set_id** | **string**| Either the unique id of the condition set, or the URL-friendly key of the condition set (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiconditionsetsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getConditionSet()`

```text
getConditionSet($proj_id, $env_id, $condition_set_id): \OpenAPI\Client\Model\ConditionSetRead
```

Get Condition Set

Gets a single condition set, if such condition set exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ConditionSetsApi($http, $config);
$result = $apiInstance->getConditionSet($proj_id, $env_id, $condition_set_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **condition_set_id** | **string**| Either the unique id of the condition set, or the URL-friendly key of the condition set (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ConditionSetRead**](../Model/ConditionSetRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiconditionsetsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listConditionSets()`

```text
listConditionSets($proj_id, $env_id, $type, $page, $per_page): \OpenAPI\Client\Model\ConditionSetRead[]
```

List Condition Sets

Lists all condition sets matching a filter.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ConditionSetsApi($http, $config);
$result = $apiInstance->listConditionSets($proj_id, $env_id, $type, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **type** | [**ConditionSetType**](../Model/ConditionSetType.md)| if provided, will return only the condition sets of the specified type. e.g: only user sets. | [optional] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\ConditionSetRead[]**](../Model/ConditionSetRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiconditionsetsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateConditionSet()`

```text
updateConditionSet($proj_id, $env_id, $condition_set_id, $condition_set_update): \OpenAPI\Client\Model\ConditionSetRead
```

Update Condition Set

Partially updates a condition set. Fields that will be provided will be completely overwritten.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ConditionSetsApi($http, $config);
$result = $apiInstance->updateConditionSet(
    $proj_id,
    $env_id,
    $condition_set_id,
    $condition_set_update,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **condition_set_id** | **string**| Either the unique id of the condition set, or the URL-friendly key of the condition set (i.e: the \&quot;slug\&quot;). | |
| **condition_set_update** | [**\OpenAPI\Client\Model\ConditionSetUpdate**](../Model/ConditionSetUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ConditionSetRead**](../Model/ConditionSetRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiconditionsetsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
