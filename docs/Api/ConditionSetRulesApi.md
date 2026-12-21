# `OpenAPI\Client\Api\ConditionSetRulesApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**assignSetPermissions()**](#assignsetpermissions) | **POST** /v2/facts/{proj_id}/{env_id}/set_rules | Assign Set Permissions |
| [**listSetPermissions()**](#listsetpermissions) | **GET** /v2/facts/{proj_id}/{env_id}/set_rules | List Set Permissions |
| [**unassignSetPermissions()**](#unassignsetpermissions) | **DELETE** /v2/facts/{proj_id}/{env_id}/set_rules | Unassign Set Permissions |


## `assignSetPermissions()`

```text
assignSetPermissions($proj_id, $env_id, $condition_set_rule_create): \OpenAPI\Client\Model\ConditionSetRuleRead[]
```

Assign Set Permissions

Grant permissions to a user set *on* a resource set.  If the permission is already granted, it is skipped.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ConditionSetRulesApi($http, $config);
$result = $apiInstance->assignSetPermissions($proj_id, $env_id, $condition_set_rule_create);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **condition_set_rule_create** | [**\OpenAPI\Client\Model\ConditionSetRuleCreate**](../Model/ConditionSetRuleCreate.md)|  | |

### Return type

[**\OpenAPI\Client\Model\ConditionSetRuleRead[]**](../Model/ConditionSetRuleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiconditionsetrulesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `listSetPermissions()`

```text
listSetPermissions($proj_id, $env_id, $user_set, $permission, $resource_set, $page, $per_page): \OpenAPI\Client\Model\ConditionSetRuleRead[]
```

List Set Permissions

Lists the condition set rules matching the filter. - If the `user_set` filter is present, will only return the permissions set of that user set. - If the `permission` filter is present, will only return the permissions sets that equals to the queried permission. - If the `resource_set` filter is present, will only return the permissions set of that resource set.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ConditionSetRulesApi($http, $config);
$result = $apiInstance->listSetPermissions(
    $proj_id,
    $env_id,
    $user_set,
    $permission,
    $resource_set,
    $page,
    $per_page,
);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **user_set** | **string**| optional user set filter, will only return rules where the permission is granted to this user set | [optional] |
| **permission** | **string**| optional permission filter, will only return condition set rules granting this permission | [optional] |
| **resource_set** | **string**| optional resource set filter, will only return rules where the permission is granted on this resource set | [optional] |
| **page** | **int**| Page number of the results to fetch, starting at 1. | [optional] [default to 1] |
| **per_page** | **int**| The number of results per page (max 100). | [optional] [default to 30] |

### Return type

[**\OpenAPI\Client\Model\ConditionSetRuleRead[]**](../Model/ConditionSetRuleRead.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiconditionsetrulesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)

## `unassignSetPermissions()`

```text
unassignSetPermissions($proj_id, $env_id, $condition_set_rule_remove)
```

Unassign Set Permissions

Revokes permissions to a user set *on* a resource set.  If the permission is not granted, it is skipped.

### Example

```php
$apiInstance = new OpenAPI\Client\Api\ConditionSetRulesApi($http, $config);
$apiInstance->unassignSetPermissions($proj_id, $env_id, $condition_set_rule_remove);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |
| **condition_set_rule_remove** | [**\OpenAPI\Client\Model\ConditionSetRuleRemove**](../Model/ConditionSetRuleRemove.md)|  | |

### Return type

void (empty response body)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: `application/json`
- **Accept**: `application/json`

[Top](#openapiclientapiconditionsetrulesapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
