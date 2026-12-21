# `OpenAPI\Client\Api\UsersElementsDataApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**elementsAssignRoleToUser()**](#elementsassignroletouser) | **POST** /v2/elements/{proj_id}/{env_id}/config/{elements_config_id}/data/users/{user_id}/roles | Assign role to user |
| [**elementsCreateUser()**](#elementscreateuser) | **POST** /v2/elements/{proj_id}/{env_id}/config/{elements_config_id}/data/users | Create user |
| [**elementsDeleteUser()**](#elementsdeleteuser) | **DELETE** /v2/elements/{proj_id}/{env_id}/config/{elements_config_id}/data/users/{user_id} | Delete user |
| [**elementsListRoles()**](#elementslistroles) | **GET** /v2/elements/{proj_id}/{env_id}/config/{elements_config_id}/data/roles | List roles |
| [**elementsListUsers()**](#elementslistusers) | **GET** /v2/elements/{proj_id}/{env_id}/config/{elements_config_id}/data/users | List users |
| [**elementsUnassignRoleFromUser()**](#elementsunassignrolefromuser) | **DELETE** /v2/elements/{proj_id}/{env_id}/config/{elements_config_id}/data/users/{user_id}/roles | Unassign role from user |
| [**setConfigActive()**](#setconfigactive) | **POST** /v2/elements/{proj_id}/{env_id}/config/{elements_config_id}/data/active | Set Config Active |


## `elementsAssignRoleToUser()`

```text
elementsAssignRoleToUser($proj_id, $env_id, $elements_config_id, $user_id, $elements_user_role_create): \OpenAPI\Client\Model\RoleAssignmentRead
```

Assign role to user

Assigns a role to the user within the tenant.  The tenant defines the scope of the assignment. In other words, the role is effective only within the tenant.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersElementsDataApi($http, $config);
$result = $apiInstance->elementsAssignRoleToUser(
    $proj_id,
    $env_id,
    $elements_config_id,
    $user_id,
    $elements_user_role_create,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **elements_config_id** | **string**| Either the unique id of the elements_config, or the URL-friendly key of the elements_config (i.e: the \&quot;slug\&quot;). | |
| **user_id** | **string**| Either the unique id of the user, or the URL-friendly key of the user (i.e: the \&quot;slug\&quot;). | |
| **elements_user_role_create** | [**\OpenAPI\Client\Model\ElementsUserRoleCreate**](../Model/ElementsUserRoleCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\RoleAssignmentRead**](../Model/RoleAssignmentRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiuserselementsdataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `elementsCreateUser()`

```text
elementsCreateUser($proj_id, $env_id, $elements_config_id, $elements_user_create): \OpenAPI\Client\Model\UserRead
```

Create user

Creates a new user inside the Permit.io system, from that point forward you may run permission checks on that user.  If the user is already created: will return 200 instead of 201, and will return the existing user object in the response body.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersElementsDataApi($http, $config);
$result = $apiInstance->elementsCreateUser(
    $proj_id,
    $env_id,
    $elements_config_id,
    $elements_user_create,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **elements_config_id** | **string**| Either the unique id of the elements_config, or the URL-friendly key of the elements_config (i.e: the \&quot;slug\&quot;). | |
| **elements_user_create** | [**\OpenAPI\Client\Model\ElementsUserCreate**](../Model/ElementsUserCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\UserRead**](../Model/UserRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiuserselementsdataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `elementsDeleteUser()`

```text
elementsDeleteUser($proj_id, $env_id, $elements_config_id, $user_id)
```

Delete user

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersElementsDataApi($http, $config);
$apiInstance->elementsDeleteUser($proj_id, $env_id, $elements_config_id, $user_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **elements_config_id** | **string**| Either the unique id of the elements_config, or the URL-friendly key of the elements_config (i.e: the \&quot;slug\&quot;). | |
| **user_id** | **string**| Either the unique id of the user, or the URL-friendly key of the user (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiuserselementsdataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `elementsListRoles()`

```text
elementsListRoles($proj_id, $env_id, $elements_config_id, $search, $page, $per_page): \OpenAPI\Client\Model\ElementsRoleRead[]
```

List roles

Lists all the users defined within an environment.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersElementsDataApi($http, $config);
$result = $apiInstance->elementsListRoles(
    $proj_id,
    $env_id,
    $elements_config_id,
    $search,
    $page,
    $per_page,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **elements_config_id** | **string**| Either the unique id of the elements_config, or the URL-friendly key of the elements_config (i.e: the \&quot;slug\&quot;). | |
| **search** | **string**| Text search for the email field | [optional] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\ElementsRoleRead[]**](../Model/ElementsRoleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiuserselementsdataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `elementsListUsers()`

```text
elementsListUsers($proj_id, $env_id, $elements_config_id, $search, $page, $per_page): \OpenAPI\Client\Model\PaginatedResultUserRead
```

List users

Lists all the users defined within an environment.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersElementsDataApi($http, $config);
$result = $apiInstance->elementsListUsers(
    $proj_id,
    $env_id,
    $elements_config_id,
    $search,
    $page,
    $per_page,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **elements_config_id** | **string**| Either the unique id of the elements_config, or the URL-friendly key of the elements_config (i.e: the \&quot;slug\&quot;). | |
| **search** | **string**| Text search for the email field | [optional] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\PaginatedResultUserRead**](../Model/PaginatedResultUserRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiuserselementsdataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `elementsUnassignRoleFromUser()`

```text
elementsUnassignRoleFromUser($proj_id, $env_id, $elements_config_id, $user_id, $elements_user_role_remove)
```

Unassign role from user

Unassigns the role from the user within the tenant.  The tenant defines the scope of the assignment. In other words, the role is effective only within the tenant.  If the role is not actually assigned, will return 404.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersElementsDataApi($http, $config);
$apiInstance->elementsUnassignRoleFromUser(
    $proj_id,
    $env_id,
    $elements_config_id,
    $user_id,
    $elements_user_role_remove,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **elements_config_id** | **string**| Either the unique id of the elements_config, or the URL-friendly key of the elements_config (i.e: the \&quot;slug\&quot;). | |
| **user_id** | **string**| Either the unique id of the user, or the URL-friendly key of the user (i.e: the \&quot;slug\&quot;). | |
| **elements_user_role_remove** | [**\OpenAPI\Client\Model\ElementsUserRoleRemove**](../Model/ElementsUserRoleRemove.md)|  | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiuserselementsdataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `setConfigActive()`

```text
setConfigActive($elements_config_id, $proj_id, $env_id)
```

Set Config Active

Updates the embed_config.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersElementsDataApi($http, $config);
$apiInstance->setConfigActive($elements_config_id, $proj_id, $env_id);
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

[Top](#openapiclientapiuserselementsdataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
