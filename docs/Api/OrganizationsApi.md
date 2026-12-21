# `OpenAPI\Client\Api\OrganizationsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**cancelInvite()**](#cancelinvite) | **DELETE** /v2/orgs/{org_id}/invites/{invite_id} | Cancel Invite |
| [**createOrganization()**](#createorganization) | **POST** /v2/orgs | Create Organization |
| [**deleteOrganization()**](#deleteorganization) | **DELETE** /v2/orgs/{org_id} | Delete Organization |
| [**getActiveOrganization()**](#getactiveorganization) | **GET** /v2/orgs/active/org | Get Active Organization |
| [**getOrganization()**](#getorganization) | **GET** /v2/orgs/{org_id} | Get Organization |
| [**inviteMembersToOrganization()**](#invitememberstoorganization) | **POST** /v2/orgs/{org_id}/invites | Invite Members To Organization |
| [**listOrganizationInvites()**](#listorganizationinvites) | **GET** /v2/orgs/{org_id}/invites | List Organization Invites |
| [**listOrganizations()**](#listorganizations) | **GET** /v2/orgs | List Organizations |
| [**updateOrganization()**](#updateorganization) | **PATCH** /v2/orgs/{org_id} | Update Organization |


## `cancelInvite()`

```text
cancelInvite($org_id, $invite_id)
```

Cancel Invite

Cancels an invite that was sent to a new member.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OrganizationsApi($http, $config);
$apiInstance->cancelInvite($org_id, $invite_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **org_id** | **string**| Either the unique id of the organization, or the URL-friendly key of the organization (i.e: the \&quot;slug\&quot;). | |
| **invite_id** | **string**| Id of the invite to cancel | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiorganizationsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `createOrganization()`

```text
createOrganization($organization_create): \OpenAPI\Client\Model\OrganizationReadWithAPIKey
```

Create Organization

Creates a new organization that will be owned by the authenticated actor (i.e: human team member or api key).

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OrganizationsApi($http, $config);
$result = $apiInstance->createOrganization($organization_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **organization_create** | [**\OpenAPI\Client\Model\OrganizationCreate**](../Model/OrganizationCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\OrganizationReadWithAPIKey**](../Model/OrganizationReadWithAPIKey.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiorganizationsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteOrganization()`

```text
deleteOrganization($org_id)
```

Delete Organization

Deletes an organization (Permit.io account) and all its related data.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OrganizationsApi($http, $config);
$apiInstance->deleteOrganization($org_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **org_id** | **string**| Either the unique id of the organization, or the URL-friendly key of the organization (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiorganizationsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getActiveOrganization()`

```text
getActiveOrganization(): \OpenAPI\Client\Model\OrganizationRead
```

Get Active Organization

Gets a single organization (Permit.io account) matching the given org_id, if such org exists and can be accessed by the authenticated actor.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OrganizationsApi($http, $config);
$result = $apiInstance->getActiveOrganization();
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

[Top](#openapiclientapiorganizationsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getOrganization()`

```text
getOrganization($org_id): \OpenAPI\Client\Model\OrganizationRead
```

Get Organization

Gets a single organization (Permit.io account) matching the given org_id, if such org exists and can be accessed by the authenticated actor.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OrganizationsApi($http, $config);
$result = $apiInstance->getOrganization($org_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **org_id** | **string**| Either the unique id of the organization, or the URL-friendly key of the organization (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\OrganizationRead**](../Model/OrganizationRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiorganizationsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `inviteMembersToOrganization()`

```text
inviteMembersToOrganization($org_id, $invite_create, $inviter_name, $inviter_email): \OpenAPI\Client\Model\MultiInviteResult
```

Invite Members To Organization

Invite new members into the organization.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OrganizationsApi($http, $config);
$result = $apiInstance->inviteMembersToOrganization(
    $org_id,
    $invite_create,
    $inviter_name,
    $inviter_email,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **org_id** | **string**| Either the unique id of the organization, or the URL-friendly key of the organization (i.e: the \&quot;slug\&quot;). | |
| **invite_create** | [**\OpenAPI\Client\Model\InviteCreate[]**](../Model/InviteCreate.md)|  | |
| **inviter_name** | **string**|  | [optional] |
| **inviter_email** | **string**|  | [optional] |

### Return type

[**\OpenAPI\Client\Model\MultiInviteResult**](../Model/MultiInviteResult.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiorganizationsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listOrganizationInvites()`

```text
listOrganizationInvites($org_id, $page, $per_page): \OpenAPI\Client\Model\InviteRead[]
```

List Organization Invites

Lists pending organization invites

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OrganizationsApi($http, $config);
$result = $apiInstance->listOrganizationInvites($org_id, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **org_id** | **string**| Either the unique id of the organization, or the URL-friendly key of the organization (i.e: the \&quot;slug\&quot;). | |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\InviteRead[]**](../Model/InviteRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiorganizationsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listOrganizations()`

```text
listOrganizations($page, $per_page): \OpenAPI\Client\Model\OrganizationRead[]
```

List Organizations

Lists all the organizations that can be accessed by the authenticated actor (i.e: human team member or api key).

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OrganizationsApi($http, $config);
$result = $apiInstance->listOrganizations($page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\OrganizationRead[]**](../Model/OrganizationRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiorganizationsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateOrganization()`

```text
updateOrganization($org_id, $organization_update): \OpenAPI\Client\Model\OrganizationRead
```

Update Organization

Updates the organization's profile.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\OrganizationsApi($http, $config);
$result = $apiInstance->updateOrganization($org_id, $organization_update);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **org_id** | **string**| Either the unique id of the organization, or the URL-friendly key of the organization (i.e: the \&quot;slug\&quot;). | |
| **organization_update** | [**\OpenAPI\Client\Model\OrganizationUpdate**](../Model/OrganizationUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\OrganizationRead**](../Model/OrganizationRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiorganizationsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
