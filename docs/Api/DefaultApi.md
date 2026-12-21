# `OpenAPI\Client\Api\DefaultApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**dummy()**](#dummy) | **GET** /v2/stress/dummy | Dummy |
| [**dummyDb()**](#dummydb) | **GET** /v2/stress/db/dummy | Dummy Db |
| [**getOrganizationV2StressDbOrganizationGet()**](#getorganizationv2stressdborganizationget) | **GET** /v2/stress/db/organization | Get Organization |
| [**getOrganizationWithAuthn()**](#getorganizationwithauthn) | **GET** /v2/stress/db/organization_auth | Get Organization With Authn |
| [**getOrganizationWithAuthz()**](#getorganizationwithauthz) | **GET** /v2/stress/db/organization_authz | Get Organization With Authz |


## `dummy()`

```text
dummy(): mixed
```

Dummy

### Example

```php
$apiInstance = new OpenAPI\Client\Api\DefaultApi($http, $publicConfig);
$result = $apiInstance->dummy();
```

### Parameters

This endpoint does not need any parameter.

### Return type

**mixed**

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapidefaultapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `dummyDb()`

```text
dummyDb(): mixed
```

Dummy Db

### Example

```php
$apiInstance = new OpenAPI\Client\Api\DefaultApi($http, $publicConfig);
$result = $apiInstance->dummyDb();
```

### Parameters

This endpoint does not need any parameter.

### Return type

**mixed**

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapidefaultapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getOrganizationV2StressDbOrganizationGet()`

```text
getOrganizationV2StressDbOrganizationGet(): \OpenAPI\Client\Model\OrganizationRead
```

Get Organization

### Example

```php
$apiInstance = new OpenAPI\Client\Api\DefaultApi($http, $publicConfig);
$result = $apiInstance->getOrganizationV2StressDbOrganizationGet();
```

### Parameters

This endpoint does not need any parameter.

### Return type

[**\OpenAPI\Client\Model\OrganizationRead**](../Model/OrganizationRead.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapidefaultapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getOrganizationWithAuthn()`

```text
getOrganizationWithAuthn(): \OpenAPI\Client\Model\OrganizationRead
```

Get Organization With Authn

### Example

```php
$apiInstance = new OpenAPI\Client\Api\DefaultApi($http, $config);
$result = $apiInstance->getOrganizationWithAuthn();
```

### Parameters

This endpoint does not need any parameter.

### Return type

[**\OpenAPI\Client\Model\OrganizationRead**](../Model/OrganizationRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapidefaultapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getOrganizationWithAuthz()`

```text
getOrganizationWithAuthz(): \OpenAPI\Client\Model\OrganizationRead
```

Get Organization With Authz

### Example

```php
$apiInstance = new OpenAPI\Client\Api\DefaultApi($http, $config);
$result = $apiInstance->getOrganizationWithAuthz();
```

### Parameters

This endpoint does not need any parameter.

### Return type

[**\OpenAPI\Client\Model\OrganizationRead**](../Model/OrganizationRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapidefaultapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
