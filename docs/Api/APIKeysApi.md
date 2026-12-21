# `OpenAPI\Client\Api\APIKeysApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**createApiKey()**](#createapikey) | **POST** /v2/api-key | Create Api Key |
| [**deleteApiKey()**](#deleteapikey) | **DELETE** /v2/api-key/{api_key_id} | Delete Api Key |
| [**getApiKey()**](#getapikey) | **GET** /v2/api-key/{api_key_id} | Get Api Key |
| [**getApiKeyScope()**](#getapikeyscope) | **GET** /v2/api-key/scope | Get Api Key Scope |
| [**getEnvironmentApiKey()**](#getenvironmentapikey) | **GET** /v2/api-key/{proj_id}/{env_id} | Get Environment Api Key |
| [**listApiKeys()**](#listapikeys) | **GET** /v2/api-key | List Api Keys |


## `createApiKey()`

```text
createApiKey($api_key_create): \OpenAPI\Client\Model\APIKeyRead
```

Create Api Key

Creates a new api_key under the active organization.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\APIKeysApi($http, $config);
$result = $apiInstance->createApiKey($api_key_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **api_key_create** | [**\OpenAPI\Client\Model\APIKeyCreate**](../Model/APIKeyCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\APIKeyRead**](../Model/APIKeyRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiapikeysapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteApiKey()`

```text
deleteApiKey($api_key_id)
```

Delete Api Key

Deletes the api_key and all its related data.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\APIKeysApi($http, $config);
$apiInstance->deleteApiKey($api_key_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **api_key_id** | **string**| The unique id of the API key | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiapikeysapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getApiKey()`

```text
getApiKey($api_key_id): \OpenAPI\Client\Model\APIKeyRead
```

Get Api Key

Gets a single api_key matching the given api_key_id, if such api_key exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\APIKeysApi($http, $config);
$result = $apiInstance->getApiKey($api_key_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **api_key_id** | **string**| The unique id of the API key | |

### Return type

[**\OpenAPI\Client\Model\APIKeyRead**](../Model/APIKeyRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiapikeysapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getApiKeyScope()`

```text
getApiKeyScope(): \OpenAPI\Client\Model\APIKeyScopeRead
```

Get Api Key Scope

### Example

```php
$apiInstance = new OpenAPI\Client\Api\APIKeysApi($http, $config);
$result = $apiInstance->getApiKeyScope();
```

### Parameters

This endpoint does not need any parameter.

### Return type

[**\OpenAPI\Client\Model\APIKeyScopeRead**](../Model/APIKeyScopeRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiapikeysapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getEnvironmentApiKey()`

```text
getEnvironmentApiKey($proj_id, $env_id): \OpenAPI\Client\Model\APIKeyRead
```

Get Environment Api Key

### Example

```php
$apiInstance = new OpenAPI\Client\Api\APIKeysApi($http, $config);
$result = $apiInstance->getEnvironmentApiKey($proj_id, $env_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\APIKeyRead**](../Model/APIKeyRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiapikeysapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listApiKeys()`

```text
listApiKeys($page, $per_page): \OpenAPI\Client\Model\PaginatedResultAPIKeyRead
```

List Api Keys

Lists all the api_keys under the active organization.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\APIKeysApi($http, $config);
$result = $apiInstance->listApiKeys($page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\PaginatedResultAPIKeyRead**](../Model/PaginatedResultAPIKeyRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiapikeysapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
