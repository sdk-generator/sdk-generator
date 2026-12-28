# What the generator produces

A PHP 8.4+ Composer package contains one SDK root, an `Api` folder with static methods and the types declared by the contract. The consumer installs the generated package with its direct dependencies. The build tool is independent of the application.

| Start with | What to check |
| --- | --- |
| OpenAPI or Swagger | [Inspect the contract](CONTRACT_INSPECTION.md) and opt into [local file resolution](FILE_REFERENCES.md) for a file graph. |
| [RAML](RAML.md) | Check includes, types and imported JSON schemas. |
| [Postman](POSTMAN.md) or [Insomnia](INSOMNIA.md) | Review variables, auth and the shapes inferred from examples. |
| [Browser capture](HAR.md) | Sanitize the capture and review the inferred routes, hosts and request bodies. |

The [Accounts walkthrough](COMPILER.md) generates and runs a working example. See [SDK usage](RUN_GENERATED_SDK.md) for authentication and error handling, [models](COLLECTIONS.md) for validation and [supported scope](SUPPORTED_SCOPE.md) for limits.

## Contracts used for the 25-package comparison

The [regeneration checks](COMPARISON.md#regeneration-with-generator-6) cover these 25 inputs. Operation counts refer to the selected contracts. The [coverage inventory](OPERATION_COVERAGE.md) lists additional routes found in provider references. Each linked SDK repository has its own release schedule.

| SDK | Operations | Source |
| --- | ---: | --- |
| [infobip-sdk](https://github.com/sdk-generator/infobip-sdk) | 1,001 | Published OpenAPI: SMS, WhatsApp, voice, email, RCS... |
| [commercetools-sdk](https://github.com/sdk-generator/commercetools-sdk) | 834 | RAML 1.0 including five additional POST operations |
| [stripe-sdk](https://github.com/sdk-generator/stripe-sdk) | 612 | Published OpenAPI 3.0 |
| [sendgrid-sdk](https://github.com/sdk-generator/sendgrid-sdk) | 391 | 46 published OpenAPI 3.1 documents merged into one |
| [marketo-sdk](https://github.com/sdk-generator/marketo-sdk) | 381 | Published Swagger 2.0, four APIs |
| [mailjet-sdk](https://github.com/sdk-generator/mailjet-sdk) | 151 | Published OpenAPI 3.1 |
| [gocardless-sdk](https://github.com/sdk-generator/gocardless-sdk) | 139 | Published OpenAPI 3.0 |
| [sendbird-sdk](https://github.com/sdk-generator/sendbird-sdk) | 92 | Published OpenAPI, with its defects repaired |
| [deepl-sdk](https://github.com/sdk-generator/deepl-sdk) | 66 | Published OpenAPI |
| [mollie-sdk](https://github.com/sdk-generator/mollie-sdk) | 61 | Mollie's own Postman collection (GPL-3.0, not copied), HAL lists typed one by one |
| [elife-sdk](https://github.com/sdk-generator/elife-sdk) | 48 | Published RAML 1.0 with draft-04 JSON schemas, one correction |
| [casafari-sdk](https://github.com/sdk-generator/casafari-sdk) | 46 | Published OpenAPI 3.1 |
| [neutrinoapi-sdk](https://github.com/sdk-generator/neutrinoapi-sdk) | 27 | Published OpenAPI |
| [floorfy-sdk](https://github.com/sdk-generator/floorfy-sdk) | 26 | Reconstructed from its documentation |
| [aplazame-sdk](https://github.com/sdk-generator/aplazame-sdk) | 23 | Reconstructed from its documentation |
| [uda-sdk](https://github.com/sdk-generator/uda-sdk) | 17 | Published OpenAPI, 24 undeclared placeholders repaired |
| [catastro-sdk](https://github.com/sdk-generator/catastro-sdk) | 16 | Written from the service's documentation |
| [trustpilot-sdk](https://github.com/sdk-generator/trustpilot-sdk) | 11 | OpenAPI 3.2 |
| [dog-ceo-sdk](https://github.com/sdk-generator/dog-ceo-sdk) | 11 | HAR of 19 real calls (no published description), no key |
| [rick-and-morty-sdk](https://github.com/sdk-generator/rick-and-morty-sdk) | 8 | Community Postman collection, no key |
| [spaceflight-news-sdk](https://github.com/sdk-generator/spaceflight-news-sdk) | 7 | Published OpenAPI, no key |
| [nager-date-sdk](https://github.com/sdk-generator/nager-date-sdk) | 6 | Published OpenAPI, no key |
| [themealdb-sdk](https://github.com/sdk-generator/themealdb-sdk) | 6 | HAR of 13 real calls (no published description), test key |
| [frankfurter-sdk](https://github.com/sdk-generator/frankfurter-sdk) | 5 | Published OpenAPI 3.1, no key |
| [restb-sdk](https://github.com/sdk-generator/restb-sdk) | 4 | Reconstructed from its public SDK |

[Redsys](https://github.com/sdk-generator/redsys-sdk) is a hand-written SDK. It is outside this generation comparison.

## Verify the local SDKs

Keep the generator and the 25 SDK checkouts in the same parent directory. Run this command from the generator checkout after installing its dependencies.

```sh
php -d memory_limit=2G ci/check-local-sdks.php /path/to/external-contracts
```

[The check](../ci/check-local-sdks.php) uses the current compiler, reads each package name and namespace from its own Composer manifest, and compares every file in `src/` and the generated dependency constraints. It ignores differences in line endings. It does not modify any checkout. Use the same input revisions to compare two generator versions.

Most inputs live in the SDK's `contract/` directory. Prepare the following three inputs in the external directory using the instructions in the respective repositories. Keep the upstream files out of Git.

- [commercetools](https://github.com/sdk-generator/commercetools-sdk/blob/master/contract/SOURCE.md) uses the patched RAML tree under `commercetools-sdk/api/`, starting at `api.raml`.
- [Mollie](https://github.com/sdk-generator/mollie-sdk/blob/master/contract/SOURCE.md) uses the prepared collection at `mollie-sdk/mollie.json`.
- [Rick and Morty](https://github.com/sdk-generator/rick-and-morty-sdk/blob/master/contract/SOURCE.md) uses `rick-and-morty-sdk/rick.postman_collection.json`.

Compare changes against the last reviewed Git revision of each SDK. Keep handwritten files outside `src/`, including extra PSR-4 mappings, examples and tests. Run each SDK's PHPUnit suite with the matching runtime before publishing. Exercise the generated calls with a simulated transport, including authentication, request bodies and typed failures. A matching source tree alone cannot verify the HTTP exchange.

When a contract contradicts its own examples, keep the smallest documented correction in the SDK that owns the input. For example, Infobip's working hours example uses weekday keys containing daily schedules. Its local contract declares the same week for requests and responses, and the SDK tests all three writes against the example.
