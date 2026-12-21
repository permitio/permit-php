# `OpenAPI\Client\Api\PolicyDecisionPointsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**getAuthenticatingPdpConfigValues()**](#getauthenticatingpdpconfigvalues) | **POST** /v2/pdps/me/config | Get connected PDP configuration and push state |
| [**getAuthenticatingPdpConfigValuesLegacy()**](#getauthenticatingpdpconfigvalueslegacy) | **GET** /v2/pdps/me/config | Get connected PDP configuration |
| [**getPdpConfigValues()**](#getpdpconfigvalues) | **GET** /v2/pdps/{proj_id}/{env_id}/configs/{pdp_id}/values | Get PDP configuration |
| [**listPdpConfigs()**](#listpdpconfigs) | **GET** /v2/pdps/{proj_id}/{env_id}/configs | List PDP configurations |
| [**rotatePdpApiKey()**](#rotatepdpapikey) | **POST** /v2/pdps/{proj_id}/{env_id}/configs/{pdp_id}/rotate-api-key | Rotate PDP API Key |


## `getAuthenticatingPdpConfigValues()`

```text
getAuthenticatingPdpConfigValues($pdp_state_update): \OpenAPI\Client\Model\RemoteConfig
```

Get connected PDP configuration and push state

Gets the configuration values for the currently authenticated PDP container.  The PDP authenticates with an API key scoped to a given Permit.io environment. The system identifies the PDP via its API key and then returns all the configuration values required for the container to run correctly.  The config values returned are considered \"overrides\", meaning they are overriding any default values given to the container by the user.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyDecisionPointsApi($http, $config);
$result = $apiInstance->getAuthenticatingPdpConfigValues($pdp_state_update);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **pdp_state_update** | [**\OpenAPI\Client\Model\PDPStateUpdate**](../Model/PDPStateUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\RemoteConfig**](../Model/RemoteConfig.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapipolicydecisionpointsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getAuthenticatingPdpConfigValuesLegacy()`

```text
getAuthenticatingPdpConfigValuesLegacy(): \OpenAPI\Client\Model\RemoteConfig
```

Get connected PDP configuration

Gets the configuration values for the currently authenticated PDP container.  The PDP authenticates with an API key scoped to a given Permit.io environment. The system identifies the PDP via its API key and then returns all the configuration values required for the container to run correctly.  The config values returned are considered \"overrides\", meaning they are overriding any default values given to the container by the user.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyDecisionPointsApi($http, $config);
$result = $apiInstance->getAuthenticatingPdpConfigValuesLegacy();
```

### Parameters

This endpoint does not need any parameter.

### Return type

[**\OpenAPI\Client\Model\RemoteConfig**](../Model/RemoteConfig.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicydecisionpointsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getPdpConfigValues()`

```text
getPdpConfigValues($proj_id, $env_id, $pdp_id): \OpenAPI\Client\Model\RemoteConfig
```

Get PDP configuration

Gets the configuration values for the PDP container with id `pdp_id`.  The config values returned are considered \"overrides\", meaning they are overriding any default values given to the container by the user.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyDecisionPointsApi($http, $config);
$result = $apiInstance->getPdpConfigValues($proj_id, $env_id, $pdp_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **pdp_id** | **string**| The unique id of the pdp | |

### Return type

[**\OpenAPI\Client\Model\RemoteConfig**](../Model/RemoteConfig.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicydecisionpointsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listPdpConfigs()`

```text
listPdpConfigs($proj_id, $env_id, $page, $per_page): \OpenAPI\Client\Model\PDPConfigRead[]
```

List PDP configurations

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyDecisionPointsApi($http, $config);
$result = $apiInstance->listPdpConfigs($proj_id, $env_id, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\PDPConfigRead[]**](../Model/PDPConfigRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicydecisionpointsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `rotatePdpApiKey()`

```text
rotatePdpApiKey($proj_id, $env_id, $pdp_id): \OpenAPI\Client\Model\PDPConfigRead
```

Rotate PDP API Key

Rotates the API key of the PDP container with id `pdp_id`.  The rotation of the API key revokes the old API key and issues a new API key to the PDP.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyDecisionPointsApi($http, $config);
$result = $apiInstance->rotatePdpApiKey($proj_id, $env_id, $pdp_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **pdp_id** | **string**| The unique id of the pdp | |

### Return type

[**\OpenAPI\Client\Model\PDPConfigRead**](../Model/PDPConfigRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicydecisionpointsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
