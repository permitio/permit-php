# `OpenAPI\Client\Api\UsersApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**assignRoleToUser()**](#assignroletouser) | **POST** /v2/facts/{proj_id}/{env_id}/users/{user_id}/roles | Assign Role To User |
| [**createUser()**](#createuser) | **POST** /v2/facts/{proj_id}/{env_id}/users | Create User |
| [**deleteUser()**](#deleteuser) | **DELETE** /v2/facts/{proj_id}/{env_id}/users/{user_id} | Delete User |
| [**getUser()**](#getuser) | **GET** /v2/facts/{proj_id}/{env_id}/users/{user_id} | Get User |
| [**listUsers()**](#listusers) | **GET** /v2/facts/{proj_id}/{env_id}/users | List Users |
| [**replaceUser()**](#replaceuser) | **PUT** /v2/facts/{proj_id}/{env_id}/users/{user_id} | Replace User |
| [**unassignRoleFromUser()**](#unassignrolefromuser) | **DELETE** /v2/facts/{proj_id}/{env_id}/users/{user_id}/roles | Unassign Role From User |
| [**updateUser()**](#updateuser) | **PATCH** /v2/facts/{proj_id}/{env_id}/users/{user_id} | Update User |


## `assignRoleToUser()`

```text
assignRoleToUser($proj_id, $env_id, $user_id, $user_role_create): \OpenAPI\Client\Model\RoleAssignmentRead
```

Assign Role To User

Assigns a role to the user within the tenant.  The tenant defines the scope of the assignment. In other words, the role is effective only within the tenant.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersApi($http, $config);
$result = $apiInstance->assignRoleToUser($proj_id, $env_id, $user_id, $user_role_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **user_id** | **string**| Either the unique id of the user, or the URL-friendly key of the user (i.e: the \&quot;slug\&quot;). | |
| **user_role_create** | [**\OpenAPI\Client\Model\UserRoleCreate**](../Model/UserRoleCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\RoleAssignmentRead**](../Model/RoleAssignmentRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiusersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `createUser()`

```text
createUser($proj_id, $env_id, $user_create): \OpenAPI\Client\Model\UserRead
```

Create User

Creates a new user inside the Permit.io system, from that point forward you may run permission checks on that user.  If the user is already created: will return 200 instead of 201, and will return the existing user object in the response body.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersApi($http, $config);
$result = $apiInstance->createUser($proj_id, $env_id, $user_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **user_create** | [**\OpenAPI\Client\Model\UserCreate**](../Model/UserCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\UserRead**](../Model/UserRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiusersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteUser()`

```text
deleteUser($proj_id, $env_id, $user_id)
```

Delete User

Deletes the user and all its related data.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersApi($http, $config);
$apiInstance->deleteUser($proj_id, $env_id, $user_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **user_id** | **string**| Either the unique id of the user, or the URL-friendly key of the user (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiusersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getUser()`

```text
getUser($proj_id, $env_id, $user_id): \OpenAPI\Client\Model\UserRead
```

Get User

Gets a user, if such user exists. Otherwise returns 404.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersApi($http, $config);
$result = $apiInstance->getUser($proj_id, $env_id, $user_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **user_id** | **string**| Either the unique id of the user, or the URL-friendly key of the user (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\UserRead**](../Model/UserRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiusersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listUsers()`

```text
listUsers($proj_id, $env_id, $search, $page, $per_page): \OpenAPI\Client\Model\PaginatedResultUserRead
```

List Users

Lists all the users defined within an environment.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersApi($http, $config);
$result = $apiInstance->listUsers($proj_id, $env_id, $search, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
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

[Top](#openapiclientapiusersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `replaceUser()`

```text
replaceUser($proj_id, $env_id, $user_id, $user_create): \OpenAPI\Client\Model\UserRead
```

Replace User

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersApi($http, $config);
$result = $apiInstance->replaceUser($proj_id, $env_id, $user_id, $user_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **user_id** | **string**| Either the unique id of the user, or the URL-friendly key of the user (i.e: the \&quot;slug\&quot;). | |
| **user_create** | [**\OpenAPI\Client\Model\UserCreate**](../Model/UserCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\UserRead**](../Model/UserRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiusersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `unassignRoleFromUser()`

```text
unassignRoleFromUser($proj_id, $env_id, $user_id, $user_role_remove): \OpenAPI\Client\Model\UserRead
```

Unassign Role From User

Unassigns the role from the user within the tenant.  The tenant defines the scope of the assignment. In other words, the role is effective only within the tenant.  If the role is not actually assigned, will return 404.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersApi($http, $config);
$result = $apiInstance->unassignRoleFromUser($proj_id, $env_id, $user_id, $user_role_remove);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **user_id** | **string**| Either the unique id of the user, or the URL-friendly key of the user (i.e: the \&quot;slug\&quot;). | |
| **user_role_remove** | [**\OpenAPI\Client\Model\UserRoleRemove**](../Model/UserRoleRemove.md)|  | |

### Return type

[**\OpenAPI\Client\Model\UserRead**](../Model/UserRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiusersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateUser()`

```text
updateUser($proj_id, $env_id, $user_id, $user_update): \OpenAPI\Client\Model\UserRead
```

Update User

Partially updates the user definition. Fields that will be provided will be completely overwritten.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\UsersApi($http, $config);
$result = $apiInstance->updateUser($proj_id, $env_id, $user_id, $user_update);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **user_id** | **string**| Either the unique id of the user, or the URL-friendly key of the user (i.e: the \&quot;slug\&quot;). | |
| **user_update** | [**\OpenAPI\Client\Model\UserUpdate**](../Model/UserUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\UserRead**](../Model/UserRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiusersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
