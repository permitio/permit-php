# `OpenAPI\Client\Api\MembersApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**deleteOrganizationMember()**](#deleteorganizationmember) | **DELETE** /v2/members/{member_id} | Delete Organization Member |
| [**getAuthenticatedMember()**](#getauthenticatedmember) | **GET** /v2/members/me | Get the authenticated account member |
| [**getOrganizationMember()**](#getorganizationmember) | **GET** /v2/members/{member_id} | Get Organization Member |
| [**listOrganizationMembers()**](#listorganizationmembers) | **GET** /v2/members | List Organization Members |
| [**updateOrganizationMember()**](#updateorganizationmember) | **PATCH** /v2/members/{member_id} | Update Organization Member |


## `deleteOrganizationMember()`

```text
deleteOrganizationMember($member_id)
```

Delete Organization Member

Deletes an account member matching the given id or email address. The member will be removed from the active account in permit.io.  If the member is the only member in its account (organization), returns 400 (bad request), due to nobody remains with access to the account, meaning deletion of the entire account (org). To completely remove an account, call DELETE `/orgs/{org}`.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\MembersApi($http, $config);
$apiInstance->deleteOrganizationMember($member_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **member_id** | **string**| Either the unique id (UUID) of the account member, or the email address of the account member. | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapimembersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getAuthenticatedMember()`

```text
getAuthenticatedMember(): \OpenAPI\Client\Model\OrgMemberRead
```

Get the authenticated account member

Gets the authenticated account member's details.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\MembersApi($http, $config);
$result = $apiInstance->getAuthenticatedMember();
```

### Parameters

This endpoint does not need any parameter.

### Return type

[**\OpenAPI\Client\Model\OrgMemberRead**](../Model/OrgMemberRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapimembersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getOrganizationMember()`

```text
getOrganizationMember($member_id): \OpenAPI\Client\Model\OrgMemberRead
```

Get Organization Member

Gets a single account member by its id or email address. matching the given member, if no such member exists under the current active account (organization), returns 404.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\MembersApi($http, $config);
$result = $apiInstance->getOrganizationMember($member_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **member_id** | **string**| Either the unique id (UUID) of the account member, or the email address of the account member. | |

### Return type

[**\OpenAPI\Client\Model\OrgMemberRead**](../Model/OrgMemberRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapimembersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listOrganizationMembers()`

```text
listOrganizationMembers($page, $per_page): \OpenAPI\Client\Model\OrgMemberRead[]
```

List Organization Members

Lists all the account members that have access to the current active account. The active account/organization is determined by the API Key used or by the authenticated session id.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\MembersApi($http, $config);
$result = $apiInstance->listOrganizationMembers($page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\OrgMemberRead[]**](../Model/OrgMemberRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapimembersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateOrganizationMember()`

```text
updateOrganizationMember($member_id, $org_member_update): \OpenAPI\Client\Model\OrgMemberRead
```

Update Organization Member

Updates an account member's settings.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\MembersApi($http, $config);
$result = $apiInstance->updateOrganizationMember($member_id, $org_member_update);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **member_id** | **string**| Either the unique id (UUID) of the account member, or the email address of the account member. | |
| **org_member_update** | [**\OpenAPI\Client\Model\OrgMemberUpdate**](../Model/OrgMemberUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\OrgMemberRead**](../Model/OrgMemberRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapimembersapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
