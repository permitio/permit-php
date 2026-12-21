# `OpenAPI\Client\Api\AuditElementsDataApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**elementsListAuditLogs()**](#elementslistauditlogs) | **GET** /v2/elements/{proj_id}/{env_id}/config/{elements_config_id}/data/audit_logs | List audit logs |


## `elementsListAuditLogs()`

```text
elementsListAuditLogs($proj_id, $env_id, $elements_config_id, $search, $page, $per_page): \OpenAPI\Client\Model\PaginatedResultAuditLog
```

List audit logs

Lists audit logs for for specific elements config (tenant scope)

### Example

```php
$apiInstance = new OpenAPI\Client\Api\AuditElementsDataApi($http, $config);
$result = $apiInstance->elementsListAuditLogs(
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

[**\OpenAPI\Client\Model\PaginatedResultAuditLog**](../Model/PaginatedResultAuditLog.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiauditelementsdataapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
