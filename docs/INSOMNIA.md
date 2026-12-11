# Insomnia v5 exports

Pass an Insomnia v5 export as the specification. A design export supplies its OpenAPI document. An HTTP collection supplies requests and examples. The generator runs both through the same OpenAPI validation and PHP emitter used for other inputs. [Insomnia export reference](https://developer.konghq.com/insomnia/import-export/#v4-and-v5-file-formats)

```sh
php bin/generate-sdk.php --inspect widgets.yaml
php bin/generate-sdk.php --strict widgets.yaml build/widgets-sdk 'Example\Widget' example/widget-sdk
cd build/widgets-sdk
composer install
```

Use `php vendor/bin/generate-sdk.php` if you installed a generator version that supports Insomnia through Composer.

## API designs

An export with `type: spec.insomnia.rest/5.0` uses the OpenAPI or Swagger document in `spec.contents`. The document can be an object or a YAML or JSON string. If the export refers to a separate file with `spec.file`, pass that OpenAPI file directly. This also lets you bundle references to other local files with `--resolve-local-references`.

## HTTP collections

An export with `type: collection.insomnia.rest/5.0` uses its `collection` entries. Folders become operation tags. The SDK keeps the HTTP methods, URLs, and path and query parameters. Each enabled header name becomes one input. Supply a combined value when the API expects a list in a header.

- Save examples of the JSON replies you want typed. The generator infers response models from those examples and uses the examples' status codes and media types. Requests with no saved response are reported during inspection.
- Export one HTTP origin per collection. Use absolute URLs or a public base environment variable such as `{{ _.base_url }}/widgets`. Write the URL directly when the export uses sub-environments or the request's folder defines its own environment. Set the server and credentials in the SDK when connecting.
- Describe request bodies as JSON, plain text, multipart, URL-encoded forms or binary. Multipart file fields become binary inputs. Add any actual file values when calling the SDK.
- Set Basic, standard Bearer or API key authentication in Insomnia's authentication settings. The SDK keeps the scheme and takes its credentials from the application's `Configuration`. Move saved Authorization headers into those settings and remove Cookie headers before importing.

Inspection reports the assumptions under `insomnia_inference`. Collection scripts are not executed. Other environments, cookie jars, WebSocket and gRPC requests, and legacy v4 exports are outside this importer's scope. To generate from an Insomnia project with those features, export or supply the relevant OpenAPI contract.
