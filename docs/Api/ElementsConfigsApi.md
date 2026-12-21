# `OpenAPI\Client\Api\ElementsConfigsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**createElementsConfig()**](#createelementsconfig) | **POST** /v2/elements/{proj_id}/{env_id}/config | Create Elements Config |
| [**deleteElementsConfig()**](#deleteelementsconfig) | **DELETE** /v2/elements/{proj_id}/{env_id}/{elements_config_id} | Delete Elements Config |
| [**getElementsConfig()**](#getelementsconfig) | **GET** /v2/elements/{proj_id}/{env_id}/config/{elements_config_id} | Get Elements Config |
| [**getElementsConfigRuntime()**](#getelementsconfigruntime) | **GET** /v2/elements/{proj_id}/{env_id}/config/{elements_config_id}/runtime | Get Elements Config Runtime |
| [**getElementsTypeConfig()**](#getelementstypeconfig) | **GET** /v2/elements/{proj_id}/{env_id}/{element_type} | Get Elements Type Config |
| [**listElementsConfigs()**](#listelementsconfigs) | **GET** /v2/elements/{proj_id}/{env_id}/config | List Elements Configs |
| [**updateElementsConfig()**](#updateelementsconfig) | **PATCH** /v2/elements/{proj_id}/{env_id}/config/{elements_config_id} | Update Elements Config |
| [**updateElementsTypePermissions()**](#updateelementstypepermissions) | **PATCH** /v2/elements/{proj_id}/{env_id}/{element_type} | Update Elements Type Permissions |


## `createElementsConfig()`

```text
createElementsConfig($proj_id, $env_id, $elements_config_create): \OpenAPI\Client\Model\ElementsConfigRead
```

Create Elements Config

Creates a new elements_config under the active organization.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ElementsConfigsApi($http, $config);
$result = $apiInstance->createElementsConfig($proj_id, $env_id, $elements_config_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **elements_config_create** | [**\OpenAPI\Client\Model\ElementsConfigCreate**](../Model/ElementsConfigCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ElementsConfigRead**](../Model/ElementsConfigRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapielementsconfigsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteElementsConfig()`

```text
deleteElementsConfig($elements_config_id, $proj_id, $env_id)
```

Delete Elements Config

Deletes the elements_config and all its related data.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ElementsConfigsApi($http, $config);
$apiInstance->deleteElementsConfig($elements_config_id, $proj_id, $env_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **elements_config_id** | **string**| Either the unique id of the elements_config, or the URL-friendly key of the elements_config (i.e: the \&quot;slug\&quot;). | |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapielementsconfigsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getElementsConfig()`

```text
getElementsConfig($proj_id, $env_id, $elements_config_id): \OpenAPI\Client\Model\ElementsConfigRead
```

Get Elements Config

Gets a single elements_config matching the given elements_config_id, if such elements_config exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ElementsConfigsApi($http, $config);
$result = $apiInstance->getElementsConfig($proj_id, $env_id, $elements_config_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **elements_config_id** | **string**| Either the unique id of the elements_config, or the URL-friendly key of the elements_config (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ElementsConfigRead**](../Model/ElementsConfigRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapielementsconfigsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getElementsConfigRuntime()`

```text
getElementsConfigRuntime($proj_id, $env_id, $elements_config_id): \OpenAPI\Client\Model\ElementsConfigRuntimeRead
```

Get Elements Config Runtime

Gets a single elements_config matching the given elements_config_id, if such elements_config exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ElementsConfigsApi($http, $config);
$result = $apiInstance->getElementsConfigRuntime($proj_id, $env_id, $elements_config_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **elements_config_id** | **string**| Either the unique id of the elements_config, or the URL-friendly key of the elements_config (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ElementsConfigRuntimeRead**](../Model/ElementsConfigRuntimeRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapielementsconfigsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getElementsTypeConfig()`

```text
getElementsTypeConfig($proj_id, $env_id, $element_type): \OpenAPI\Client\Model\ElementsEnvTypeRead
```

Get Elements Type Config

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ElementsConfigsApi($http, $config);
$result = $apiInstance->getElementsTypeConfig($proj_id, $env_id, $element_type);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **element_type** | [**ElementsType**](../Model/ElementsType.md)| Either the unique id of the elements_type, or the URL-friendly key of the elements_type (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ElementsEnvTypeRead**](../Model/ElementsEnvTypeRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapielementsconfigsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listElementsConfigs()`

```text
listElementsConfigs($proj_id, $env_id, $page, $per_page): \OpenAPI\Client\Model\PaginatedResultElementsConfigRead
```

List Elements Configs

Lists all the elements_configs under the active organization.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ElementsConfigsApi($http, $config);
$result = $apiInstance->listElementsConfigs($proj_id, $env_id, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\PaginatedResultElementsConfigRead**](../Model/PaginatedResultElementsConfigRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapielementsconfigsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateElementsConfig()`

```text
updateElementsConfig($elements_config_id, $proj_id, $env_id, $elements_config_update): \OpenAPI\Client\Model\ElementsConfigRead
```

Update Elements Config

Updates the elements_config.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ElementsConfigsApi($http, $config);
$result = $apiInstance->updateElementsConfig(
    $elements_config_id,
    $proj_id,
    $env_id,
    $elements_config_update,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **elements_config_id** | **string**| Either the unique id of the elements_config, or the URL-friendly key of the elements_config (i.e: the \&quot;slug\&quot;). | |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **elements_config_update** | [**\OpenAPI\Client\Model\ElementsConfigUpdate**](../Model/ElementsConfigUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ElementsConfigRead**](../Model/ElementsConfigRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapielementsconfigsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateElementsTypePermissions()`

```text
updateElementsTypePermissions($element_type, $proj_id, $env_id, $elements_env_type_update): \OpenAPI\Client\Model\ElementsEnvTypeRead
```

Update Elements Type Permissions

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ElementsConfigsApi($http, $config);
$result = $apiInstance->updateElementsTypePermissions(
    $element_type,
    $proj_id,
    $env_id,
    $elements_env_type_update,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **element_type** | [**ElementsType**](../Model/ElementsType.md)| Either the unique id of the elements_type, or the URL-friendly key of the elements_type (i.e: the \&quot;slug\&quot;). | |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **elements_env_type_update** | [**\OpenAPI\Client\Model\ElementsEnvTypeUpdate**](../Model/ElementsEnvTypeUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ElementsEnvTypeRead**](../Model/ElementsEnvTypeRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapielementsconfigsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
