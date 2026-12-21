# `OpenAPI\Client\Api\ProjectsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**createProject()**](#createproject) | **POST** /v2/projects | Create Project |
| [**deleteProject()**](#deleteproject) | **DELETE** /v2/projects/{proj_id} | Delete Project |
| [**getProject()**](#getproject) | **GET** /v2/projects/{proj_id} | Get Project |
| [**listProjects()**](#listprojects) | **GET** /v2/projects | List Projects |
| [**updateProject()**](#updateproject) | **PATCH** /v2/projects/{proj_id} | Update Project |


## `createProject()`

```text
createProject($project_create): \OpenAPI\Client\Model\ProjectRead
```

Create Project

Creates a new project under the active organization.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ProjectsApi($http, $config);
$result = $apiInstance->createProject($project_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **project_create** | [**\OpenAPI\Client\Model\ProjectCreate**](../Model/ProjectCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ProjectRead**](../Model/ProjectRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiprojectsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `deleteProject()`

```text
deleteProject($proj_id)
```

Delete Project

Deletes the project and all its related data.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ProjectsApi($http, $config);
$apiInstance->deleteProject($proj_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiprojectsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `getProject()`

```text
getProject($proj_id): \OpenAPI\Client\Model\ProjectRead
```

Get Project

Gets a single project matching the given proj_id, if such project exists.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ProjectsApi($http, $config);
$result = $apiInstance->getProject($proj_id);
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

[Top](#openapiclientapiprojectsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listProjects()`

```text
listProjects($page, $per_page): \OpenAPI\Client\Model\ProjectRead[]
```

List Projects

Lists all the projects under the active organization.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ProjectsApi($http, $config);
$result = $apiInstance->listProjects($page, $per_page);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\ProjectRead[]**](../Model/ProjectRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiprojectsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `updateProject()`

```text
updateProject($proj_id, $project_update): \OpenAPI\Client\Model\ProjectRead
```

Update Project

Updates the project.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ProjectsApi($http, $config);
$result = $apiInstance->updateProject($proj_id, $project_update);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **project_update** | [**\OpenAPI\Client\Model\ProjectUpdate**](../Model/ProjectUpdate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ProjectRead**](../Model/ProjectRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiprojectsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
