# `OpenAPI\Client\Api\PolicyApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**getOpalDataSources()**](#getopaldatasources) | **GET** /v2/opal/data/config | Get Opal Data Sources |
| [**getOpalDataSourcesOpalDataConfigGet()**](#getopaldatasourcesopaldataconfigget) | **GET** /opal/data/config | Get Opal Data Sources |


## `getOpalDataSources()`

```text
getOpalDataSources($token): \OpenAPI\Client\Model\DataSourceConfig
```

Get Opal Data Sources

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyApi($http, $publicConfig);
$result = $apiInstance->getOpalDataSources($token);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **token** | **string**|  | [optional] |

### Return type

[**\OpenAPI\Client\Model\DataSourceConfig**](../Model/DataSourceConfig.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicyapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getOpalDataSourcesOpalDataConfigGet()`

```text
getOpalDataSourcesOpalDataConfigGet($token): \OpenAPI\Client\Model\DataSourceConfig
```

Get Opal Data Sources

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyApi($http, $publicConfig);
$result = $apiInstance->getOpalDataSourcesOpalDataConfigGet($token);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **token** | **string**|  | [optional] |

### Return type

[**\OpenAPI\Client\Model\DataSourceConfig**](../Model/DataSourceConfig.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicyapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
