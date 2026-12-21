# `OpenAPI\Client\Api\AuthenticationApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**devLogin()**](#devlogin) | **POST** /v2/auth/devlogin | (DEV MODE) Login |
| [**elementsLoginAs()**](#elementsloginas) | **POST** /v2/auth/elements_login_as | Elements Login As |
| [**login()**](#login) | **POST** /v2/auth/login | Login |
| [**loginElements()**](#loginelements) | **GET** /v2/auth/login_elements | Login Elements |
| [**logoutGet()**](#logoutget) | **GET** /v2/auth/logout | Logout Get |
| [**logoutPost()**](#logoutpost) | **POST** /v2/auth/logout | Logout Post |
| [**me()**](#me) | **GET** /v2/auth/me | Me |
| [**switchOrganization()**](#switchorganization) | **POST** /v2/auth/switch_org/{org_id} | Switch Organization |


## `devLogin()`

```text
devLogin($dev_login)
```

(DEV MODE) Login

The dev-login endpoints allows a developer inside permit.io to log in with an email address.  THIS IS ONLY AVAILABLE IN DEV MODE.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\AuthenticationApi($http, $publicConfig);
$apiInstance->devLogin($dev_login);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **dev_login** | [**\OpenAPI\Client\Model\DevLogin**](../Model/DevLogin.md)|  | |

### Return type

void (empty response body)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiauthenticationapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `elementsLoginAs()`

```text
elementsLoginAs($user_login_request_input): \OpenAPI\Client\Model\EmbeddedLoginRequestOutput
```

Elements Login As

### Example

```php
$apiInstance = new OpenAPI\Client\Api\AuthenticationApi($http, $config);
$result = $apiInstance->elementsLoginAs($user_login_request_input);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **user_login_request_input** | [**\OpenAPI\Client\Model\UserLoginRequestInput**](../Model/UserLoginRequestInput.md)|  | |

### Return type

[**\OpenAPI\Client\Model\EmbeddedLoginRequestOutput**](../Model/EmbeddedLoginRequestOutput.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiauthenticationapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `login()`

```text
login($invite_code): \OpenAPI\Client\Model\LoginResult
```

Login

The login endpoint allows the frontend app to exchange a user JWT with a user session. The user session is stored on an httpOnly + secure cookie.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\AuthenticationApi($http, $config);
$result = $apiInstance->login($invite_code);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **invite_code** | **string**| An optional invite code to an existing organization. If the invite code is provided and is valid, the member will gain access to that organization. | [optional] |

### Return type

[**\OpenAPI\Client\Model\LoginResult**](../Model/LoginResult.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiauthenticationapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `loginElements()`

```text
loginElements($token): \OpenAPI\Client\Model\LoginResult
```

Login Elements

The login endpoint allows the frontend app to exchange a user JWT with a user session. The user session is stored on an httpOnly + secure cookie.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\AuthenticationApi($http, $publicConfig);
$result = $apiInstance->loginElements($token);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **token** | **string**|  | |

### Return type

[**\OpenAPI\Client\Model\LoginResult**](../Model/LoginResult.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiauthenticationapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `logoutGet()`

```text
logoutGet()
```

Logout Get

The logout endpoint deletes the session cookie of a logged in user and invalidates cached VCs.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\AuthenticationApi($http, $publicConfig);
$apiInstance->logoutGet();
```

### Parameters

This endpoint does not need any parameter.

### Return type

void (empty response body)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiauthenticationapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `logoutPost()`

```text
logoutPost()
```

Logout Post

The logout endpoint deletes the session cookie of a logged in user and invalidates cached VCs.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\AuthenticationApi($http, $publicConfig);
$apiInstance->logoutPost();
```

### Parameters

This endpoint does not need any parameter.

### Return type

void (empty response body)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiauthenticationapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `me()`

```text
me(): \OpenAPI\Client\Model\AuthnMeRead
```

Me

### Example

```php
$apiInstance = new OpenAPI\Client\Api\AuthenticationApi($http, $config);
$result = $apiInstance->me();
```

### Parameters

This endpoint does not need any parameter.

### Return type

[**\OpenAPI\Client\Model\AuthnMeRead**](../Model/AuthnMeRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiauthenticationapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `switchOrganization()`

```text
switchOrganization($org_id): \OpenAPI\Client\Model\LoginResult
```

Switch Organization

Allows the user to switch his active organization (manipulates the user's login session).  This route will return a new login cookie to the user.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\AuthenticationApi($http, $publicConfig);
$result = $apiInstance->switchOrganization($org_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **org_id** | **string**| the organization id the user wishes to switch to as the active org on the session | |

### Return type

[**\OpenAPI\Client\Model\LoginResult**](../Model/LoginResult.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiauthenticationapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
