# `OpenAPI\Client\Api\DecisionLogsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**listPdpDecisionLogs()**](#listpdpdecisionlogs) | **GET** /v2/pdps/{proj_id}/{env_id}/decision-logs/{pdp_id} | List PDP Decisions |


## `listPdpDecisionLogs()`

```text
listPdpDecisionLogs($proj_id, $env_id, $pdp_id, $users, $approved, $resources, $timestamp_from, $timestamp_to, $page, $per_page): \OpenAPI\Client\Model\PaginatedResultOPADecisionLog
```

List PDP Decisions

### Example

```php
$apiInstance = new OpenAPI\Client\Api\DecisionLogsApi($http, $config);
$result = $apiInstance->listPdpDecisionLogs(
    $proj_id,
    $env_id,
    $pdp_id,
    $users,
    $approved,
    $resources,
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
| **pdp_id** | **string**| The unique id of the pdp | |
| **users** | **string[]**| List of user IDs to filter by | [optional] |
| **approved** | **bool**| Filter by approved decisions | [optional] |
| **resources** | **string[]**| Filter by resources | [optional] |
| **timestamp_from** | **int**| Filter by timestamp from | [optional] |
| **timestamp_to** | **int**| Filter by timestamp to | [optional] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\PaginatedResultOPADecisionLog**](../Model/PaginatedResultOPADecisionLog.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapidecisionlogsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
