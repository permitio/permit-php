# `OpenAPI\Client\Api\AuditLogsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**getDetailedAuditLog()**](#getdetailedauditlog) | **GET** /v2/pdps/{proj_id}/{env_id}/audit_logs/{log_id} | Get detailed audit log |
| [**listAuditLogs()**](#listauditlogs) | **GET** /v2/pdps/{proj_id}/{env_id}/audit_logs | List Audit Logs |


## `getDetailedAuditLog()`

```text
getDetailedAuditLog($proj_id, $env_id, $log_id): \OpenAPI\Client\Model\DetailedAuditLog
```

Get detailed audit log

### Example

```php
$apiInstance = new OpenAPI\Client\Api\AuditLogsApi($http, $config);
$result = $apiInstance->getDetailedAuditLog($proj_id, $env_id, $log_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **log_id** | **string**| The unique id of the audit log | |

### Return type

[**\OpenAPI\Client\Model\DetailedAuditLog**](../Model/DetailedAuditLog.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiauditlogsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listAuditLogs()`

```text
listAuditLogs($proj_id, $env_id, $pdp_id, $users, $decision, $resources, $tenant, $action, $timestamp_from, $timestamp_to, $page, $per_page): \OpenAPI\Client\Model\PaginatedResultAuditLog
```

List Audit Logs

### Example

```php
$apiInstance = new OpenAPI\Client\Api\AuditLogsApi($http, $config);
$result = $apiInstance->listAuditLogs(
    $proj_id,
    $env_id,
    $pdp_id,
    $users,
    $decision,
    $resources,
    $tenant,
    $action,
    $timestamp_from,
    $timestamp_to,
    $page,
    $per_page,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **pdp_id** | **string**| Filter by pdp config id | [optional] |
| **users** | **string[]**| List of user keys or emails to filter by | [optional] |
| **decision** | **bool**| Filter by decision result | [optional] |
| **resources** | **string[]**| Filter by resources | [optional] |
| **tenant** | **string**| Filter by tenant | [optional] |
| **action** | **string**| Filter by action | [optional] |
| **timestamp_from** | **int**| Filter by timestamp from | [optional] |
| **timestamp_to** | **int**| Filter by timestamp to | [optional] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\PaginatedResultAuditLog**](../Model/PaginatedResultAuditLog.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiauditlogsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
