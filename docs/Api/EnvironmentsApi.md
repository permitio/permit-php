# `OpenAPI\Client\Api\EnvironmentsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**createEnvironment()**](#createenvironment) | **POST** /v2/projects/{proj_id}/envs | Create Environment |
| [**deleteEnvironment()**](#deleteenvironment) | **DELETE** /v2/projects/{proj_id}/envs/{env_id} | Delete Environment |
| [**getEnvironment()**](#getenvironment) | **GET** /v2/projects/{proj_id}/envs/{env_id} | Get Environment |
| [**listEnvironments()**](#listenvironments) | **GET** /v2/projects/{proj_id}/envs | List Environments |
| [**statsEnvironments()**](#statsenvironments) | **GET** /v2/projects/{proj_id}/envs/{env_id}/stats | Stats Environments |
| [**updateEnvironment()**](#updateenvironment) | **PATCH** /v2/projects/{proj_id}/envs/{env_id} | Update Environment |


## `createEnvironment()`

```text
createEnvironment($proj_id, $environment_create): \OpenAPI\Client\Model\EnvironmentRead
```

Create Environment

Creates a new environment under a given project.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\EnvironmentsApi($http, $config);
$result = $apiInstance->createEnvironment($proj_id, $environment_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **environment_create** | [**\OpenAPI\Client\Model\EnvironmentCreate**](../Model/EnvironmentCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\EnvironmentRead**](../Model/EnvironmentRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapienvironmentsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteEnvironment()`

```text
deleteEnvironment($proj_id, $env_id)
```

Delete Environment

Deletes an environment and all its related data.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\EnvironmentsApi($http, $config);
$apiInstance->deleteEnvironment($proj_id, $env_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapienvironmentsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getEnvironment()`

```text
getEnvironment($proj_id, $env_id): \OpenAPI\Client\Model\EnvironmentRead
```

Get Environment

Gets a single environment matching the given env_id, if such environment exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\EnvironmentsApi($http, $config);
$result = $apiInstance->getEnvironment($proj_id, $env_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\EnvironmentRead**](../Model/EnvironmentRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapienvironmentsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listEnvironments()`

```text
listEnvironments($proj_id, $page, $per_page): \OpenAPI\Client\Model\EnvironmentRead[]
```

List Environments

Lists all the environments under a given project.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\EnvironmentsApi($http, $config);
$result = $apiInstance->listEnvironments($proj_id, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\EnvironmentRead[]**](../Model/EnvironmentRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapienvironmentsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `statsEnvironments()`

```text
statsEnvironments($proj_id, $env_id): \OpenAPI\Client\Model\EnvironmentStats
```

Stats Environments

### Example

```php
$apiInstance = new OpenAPI\Client\Api\EnvironmentsApi($http, $config);
$result = $apiInstance->statsEnvironments($proj_id, $env_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\EnvironmentStats**](../Model/EnvironmentStats.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapienvironmentsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateEnvironment()`

```text
updateEnvironment($proj_id, $env_id, $environment_update): \OpenAPI\Client\Model\EnvironmentRead
```

Update Environment

Updates the environment.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\EnvironmentsApi($http, $config);
$result = $apiInstance->updateEnvironment($proj_id, $env_id, $environment_update);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **environment_update** | [**\OpenAPI\Client\Model\EnvironmentUpdate**](../Model/EnvironmentUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\EnvironmentRead**](../Model/EnvironmentRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapienvironmentsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
