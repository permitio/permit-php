# `OpenAPI\Client\Api\PolicyGitRepositoriesApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**activatePolicyRepo()**](#activatepolicyrepo) | **PUT** /v2/projects/{proj_id}/repos/{repo_id}/activate | Activate Policy Repo |
| [**createPolicyRepo()**](#createpolicyrepo) | **POST** /v2/projects/{proj_id}/repos | Create Policy Repo |
| [**deletePolicyRepo()**](#deletepolicyrepo) | **DELETE** /v2/projects/{proj_id}/repos/{repo_id} | Delete Policy Repo |
| [**disableActivePolicyRepo()**](#disableactivepolicyrepo) | **PUT** /v2/projects/{proj_id}/repos/disable | Disable Active Policy Repo |
| [**getActivePolicyRepo()**](#getactivepolicyrepo) | **GET** /v2/projects/{proj_id}/repos/active | Get Active Policy Repo |
| [**getPolicyRepo()**](#getpolicyrepo) | **GET** /v2/projects/{proj_id}/repos/{repo_id} | Get Policy Repo |
| [**listPolicyRepos()**](#listpolicyrepos) | **GET** /v2/projects/{proj_id}/repos | List Policy Repos |


## `activatePolicyRepo()`

```text
activatePolicyRepo($proj_id, $repo_id): \OpenAPI\Client\Model\ProjectRead
```

Activate Policy Repo

Disable the currently active policy repo, this action means to turn off the gitops feature. If there is no active policy repo, this action will do nothing.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyGitRepositoriesApi($http, $config);
$result = $apiInstance->activatePolicyRepo($proj_id, $repo_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **repo_id** | **string**| Either the unique id of the policy repo, or the URL-friendly key of the policy repo (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ProjectRead**](../Model/ProjectRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicygitrepositoriesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `createPolicyRepo()`

```text
createPolicyRepo($proj_id, $policy_repo_create): \OpenAPI\Client\Model\PolicyRepoRead
```

Create Policy Repo

Creates a new policy repository configuration under a given project. The given repository is created with status 'pending', it will be changed and used as the 'active' repository for the policy only after a successful attempt to use it. The repository main branch must be present in the remote.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyGitRepositoriesApi($http, $config);
$result = $apiInstance->createPolicyRepo($proj_id, $policy_repo_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **policy_repo_create** | [**\OpenAPI\Client\Model\PolicyRepoCreate**](../Model/PolicyRepoCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\PolicyRepoRead**](../Model/PolicyRepoRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapipolicygitrepositoriesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deletePolicyRepo()`

```text
deletePolicyRepo($proj_id, $repo_id)
```

Delete Policy Repo

Deletes an environment and all its related data.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyGitRepositoriesApi($http, $config);
$apiInstance->deletePolicyRepo($proj_id, $repo_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **repo_id** | **string**| Either the unique id of the policy repo, or the URL-friendly key of the policy repo (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicygitrepositoriesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `disableActivePolicyRepo()`

```text
disableActivePolicyRepo($proj_id): \OpenAPI\Client\Model\ProjectRead
```

Disable Active Policy Repo

Disable the currently active policy repo, this action means to turn off the gitops feature. If there is no active policy repo, this action will do nothing.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyGitRepositoriesApi($http, $config);
$result = $apiInstance->disableActivePolicyRepo($proj_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\ProjectRead**](../Model/ProjectRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicygitrepositoriesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getActivePolicyRepo()`

```text
getActivePolicyRepo($proj_id): \OpenAPI\Client\Model\PolicyRepoRead
```

Get Active Policy Repo

Gets the currently active repository, if such repository exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyGitRepositoriesApi($http, $config);
$result = $apiInstance->getActivePolicyRepo($proj_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\PolicyRepoRead**](../Model/PolicyRepoRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicygitrepositoriesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getPolicyRepo()`

```text
getPolicyRepo($proj_id, $repo_id): \OpenAPI\Client\Model\PolicyRepoRead
```

Get Policy Repo

Gets a single repository matching the given repo_id, if such repository exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyGitRepositoriesApi($http, $config);
$result = $apiInstance->getPolicyRepo($proj_id, $repo_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **repo_id** | **string**| Either the unique id of the policy repo, or the URL-friendly key of the policy repo (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\PolicyRepoRead**](../Model/PolicyRepoRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicygitrepositoriesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listPolicyRepos()`

```text
listPolicyRepos($proj_id, $page, $per_page): \OpenAPI\Client\Model\PolicyRepoRead[]
```

List Policy Repos

Lists all the policy repositories under a given project.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\PolicyGitRepositoriesApi($http, $config);
$result = $apiInstance->listPolicyRepos($proj_id, $page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\PolicyRepoRead[]**](../Model/PolicyRepoRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapipolicygitrepositoriesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
