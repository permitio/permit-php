# `OpenAPI\Client\Api\UserAttributesApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**createUserAttribute()**](#createuserattribute) | **POST** /v2/schema/{proj_id}/{env_id}/users/attributes | Create User Attribute |
| [**deleteUserAttribute()**](#deleteuserattribute) | **DELETE** /v2/schema/{proj_id}/{env_id}/users/attributes/{attribute_id} | Delete User Attribute |
| [**getUserAttribute()**](#getuserattribute) | **GET** /v2/schema/{proj_id}/{env_id}/users/attributes/{attribute_id} | Get User Attribute |
| [**listUserAttributes()**](#listuserattributes) | **GET** /v2/schema/{proj_id}/{env_id}/users/attributes | List User Attributes |
| [**updateUserAttribute()**](#updateuserattribute) | **PATCH** /v2/schema/{proj_id}/{env_id}/users/attributes/{attribute_id} | Update User Attribute |


## `createUserAttribute()`

```text
createUserAttribute($proj_id, $env_id, $resource_attribute_create, $resource_id): \OpenAPI\Client\Model\ResourceAttributeRead
```

Create User Attribute

Creates a new attribute for the User resource.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UserAttributesApi($http, $config);
$result = $apiInstance->createUserAttribute(
    $proj_id,
    $env_id,
    $resource_attribute_create,
    $resource_id,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_attribute_create** | [**\OpenAPI\Client\Model\ResourceAttributeCreate**](../Model/ResourceAttributeCreate.md)|  | |
| **resource_id** | **string**|  | [optional] [default to &#39;__user&#39;] |

### Return type

[**\OpenAPI\Client\Model\ResourceAttributeRead**](../Model/ResourceAttributeRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiuserattributesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteUserAttribute()`

```text
deleteUserAttribute($proj_id, $env_id, $attribute_id, $resource_id, $page, $per_page)
```

Delete User Attribute

Deletes the attribute and all its related data.  Note: If the attribute is used by policies, removing it will cause the attribute to evaluate as `undefined`.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UserAttributesApi($http, $config);
$apiInstance->deleteUserAttribute($proj_id, $env_id, $attribute_id, $resource_id, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **attribute_id** | **string**| Either the unique id of the attribute, or the URL-friendly key of the attribute (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**|  | [optional] [default to &#39;__user&#39;] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiuserattributesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getUserAttribute()`

```text
getUserAttribute($proj_id, $env_id, $attribute_id, $resource_id): \OpenAPI\Client\Model\ResourceAttributeRead
```

Get User Attribute

Gets a single attribute defined on the User resource, if such attribute exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UserAttributesApi($http, $config);
$result = $apiInstance->getUserAttribute($proj_id, $env_id, $attribute_id, $resource_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **attribute_id** | **string**| Either the unique id of the attribute, or the URL-friendly key of the attribute (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**|  | [optional] [default to &#39;__user&#39;] |

### Return type

[**\OpenAPI\Client\Model\ResourceAttributeRead**](../Model/ResourceAttributeRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiuserattributesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listUserAttributes()`

```text
listUserAttributes($proj_id, $env_id, $resource_id, $page, $per_page): \OpenAPI\Client\Model\ResourceAttributeRead[]
```

List User Attributes

Lists all the attributes defined on the User resource.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UserAttributesApi($http, $config);
$result = $apiInstance->listUserAttributes($proj_id, $env_id, $resource_id, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **resource_id** | **string**|  | [optional] [default to &#39;__user&#39;] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\ResourceAttributeRead[]**](../Model/ResourceAttributeRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiuserattributesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateUserAttribute()`

```text
updateUserAttribute($proj_id, $env_id, $attribute_id, $resource_attribute_update, $resource_id): \OpenAPI\Client\Model\ResourceAttributeRead
```

Update User Attribute

Partially updates the attribute defined on the User resource. Fields that will be provided will be completely overwritten.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UserAttributesApi($http, $config);
$result = $apiInstance->updateUserAttribute(
    $proj_id,
    $env_id,
    $attribute_id,
    $resource_attribute_update,
    $resource_id,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **attribute_id** | **string**| Either the unique id of the attribute, or the URL-friendly key of the attribute (i.e: the \&quot;slug\&quot;). | |
| **resource_attribute_update** | [**\OpenAPI\Client\Model\ResourceAttributeUpdate**](../Model/ResourceAttributeUpdate.md)|  | |
| **resource_id** | **string**|  | [optional] [default to &#39;__user&#39;] |

### Return type

[**\OpenAPI\Client\Model\ResourceAttributeRead**](../Model/ResourceAttributeRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiuserattributesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
