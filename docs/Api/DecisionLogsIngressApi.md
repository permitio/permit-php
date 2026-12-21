# `OpenAPI\Client\Api\DecisionLogsIngressApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**insertOpaDecisionLogs()**](#insertopadecisionlogs) | **POST** /v2/decision-logs/ingress | OPA Decision Logs Ingress |


## `insertOpaDecisionLogs()`

```text
insertOpaDecisionLogs($request_body)
```

OPA Decision Logs Ingress

This ingress endpoint captures OPA decision logs.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\DecisionLogsIngressApi($http, $config);
$apiInstance->insertOpaDecisionLogs($request_body);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **request_body** | **object[]**|  | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapidecisionlogsingressapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
