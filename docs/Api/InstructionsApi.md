# `OpenAPI\Client\Api\InstructionsApi`

Use the [management client setup](../README.md#configure-the-client) for these calls.
Supply the arguments listed under each method. See its authorization requirements before use.

| Method | HTTP request | Description |
| ------------- | ------------- | ------------- |
| [**listLanguageInstructions()**](#listlanguageinstructions) | **GET** /v2/{proj_id}/{env_id}/get_instructions | List Language Instructions |


## `listLanguageInstructions()`

```text
listLanguageInstructions($proj_id, $env_id): \OpenAPI\Client\Model\LanguageInstructions[]
```

List Language Instructions

Lists pending organization invites

### Example

```php
$apiInstance = new OpenAPI\Client\Api\InstructionsApi($http, $config);
$result = $apiInstance->listLanguageInstructions($proj_id, $env_id);
```

### Parameters

| Name | Type | Description  | Notes |
| ------------- | ------------- | ------------- | ------------- |
| **proj_id** | **string**| Either the unique id of the project, or the URL-friendly key of the project (i.e: the \&quot;slug\&quot;). | |
| **env_id** | **string**| Either the unique id of the environment, or the URL-friendly key of the environment (i.e: the \&quot;slug\&quot;). | |

### Return type

[**\OpenAPI\Client\Model\LanguageInstructions[]**](../Model/LanguageInstructions.md)

### Authorization

[HTTPBearer](../README.md#httpbearer)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: `application/json`

[Top](#openapiclientapiinstructionsapi) [API list](../README.md#endpoints)
[Model list](../README.md#models)
[README](../../README.md)
