# Operation coverage for the Runtime 4 preview

Review of 24 December 2026. **All 3,989 HTTP operations in the 25 selected inputs have a callable SDK method.** The inputs have limits. We identified **209 additional method and path pairs** in 24 comparable public references. A further 15 belong to separate contracts, a premium version or a deprecated API.

[Download the operation gap list](operation-gaps.csv). Each row identifies the SDK, scope, HTTP method, path and source. Filter on `reference` for the 209 differences. Paths follow each source's base URL. Review the source before adding a route to an SDK.

## How to read the inventory

- **Local** counts distinct outgoing HTTP operations. We counted the input independently of the compiler, matched each method and path to generated PHP and invoked it in Docker with a simulated transport. Each call had to issue exactly one request with the right method and resolved path and handle the synthetic HTTP 599 response. This checks dispatch and error handling. Service acceptance, all body formats and successful response shapes need separate tests.
- **Matched** counts operations present in both the SDK and the public reference. **Reference** is the number of unique operations in the selected comparison scope. **Missing** counts reference routes outside the SDK. **Local only** counts the reverse difference. Keep these routes under review before removing anything.
- Different path variable names match at the same position. For example, Infobip calls the final parameter of `DELETE /whatsapp/2/senders/{sender}/templates/{templateName}` by name. The generated group calls it `id` and expects the template name. The comparison accounts for Mollie's `/v2` base. Selecting a different server, changing a query or switching credentials does not create another path.
- The 4,011 source entries include 108 HAR and Postman requests that map to 86 operations. A recording covers the examples it contains. The GraphQL endpoint in Rick and Morty counts as one POST regardless of the number of fields in its query.

| SDK | Input | Local | Matched | Reference | Missing | Local only | Sources |
| --- | --- | ---: | ---: | ---: | ---: | ---: | --- |
| Aplazame | OpenAPI 3.0.3 | 23 | 23 | 27 | 4 | 0 | [1](https://aplazame.com/en/docs/api/campaigns/) [2](https://aplazame.com/en/docs/api/campaigns/articles/) [3](https://aplazame.com/en/docs/api/checkout-creation/) [4](https://aplazame.com/en/docs/api/checkout-offline/) [5](https://aplazame.com/en/docs/api/orders/) |
| Casafari | OpenAPI 3.1.0 | 46 | 46 | 46 | 0 | 0 | [1](https://docs.api.casafari.com/openapi.json) |
| Catastro | OpenAPI 3.0.3 | 16 | 16 | 16 | 0 | 0 | [1](https://ovc.catastro.meh.es/OVCServWeb/OVCWcfCallejero/COVCCallejero.svc/json/help) [2](https://ovc.catastro.meh.es/OVCServWeb/OVCWcfCallejero/COVCCallejeroCodigos.svc/json/help) [3](https://ovc.catastro.meh.es/OVCServWeb/OVCWcfCallejero/COVCCoordenadas.svc/json/help) |
| commercetools | RAML | 834 | 834 | 834 | 0 | 0 | [1](https://github.com/commercetools/commercetools-api-reference/tree/7758d002e66342dec67197c2d6f0605e76e083ea/api-specs/api) |
| DeepL | OpenAPI 3.0.3 | 66 | 66 | 66 | 0 | 0 | [1](https://github.com/DeepLcom/openapi/blob/main/openapi.json) |
| Dog CEO | HAR | 11 | 11 | 19 | 8 | 0 | [1](https://github.com/ElliottLandsborough/dog-ceo-api#endpoints) |
| eLife | RAML | 48 | 47 | 47 | 0 | 1 | [1](https://github.com/elifesciences/api-raml/blob/22256ee0732b9a04b6a508d8b6747fa5e2225b79/dist/api.raml) |
| Floorfy | OpenAPI 3.0.3 | 26 | 26 | 33 | 7 | 0 | [1](https://developers.floorfy.com/reference/agencies/) [2](https://developers.floorfy.com/reference/partners/) |
| Frankfurter | OpenAPI 3.1.2 | 5 | 5 | 5 | 0 | 0 | [1](https://api.frankfurter.dev/v1/openapi.json) |
| GoCardless | OpenAPI 3.0.0 | 139 | 139 | 139 | 0 | 0 | [1](https://docs.gocardless.com/openapi-schema-public.json) |
| Infobip | OpenAPI 3.1.0 | 1001 | 999 | 1044 | 45 | 2 | [1](https://api.infobip.com/platform/1/openapi) |
| Mailjet | OpenAPI 3.1.0 | 151 | 151 | 153 | 2 | 0 | [1](https://dev.mailjet.com/_bundle/openapi/openapi-mailjet.yaml) |
| Marketo | Swagger 2.0 | 381 | 381 | 381 | 0 | 0 | [1](https://github.com/AdobeDocs/marketo-apis/blob/main/static/swagger-asset.json) [2](https://github.com/AdobeDocs/marketo-apis/blob/main/static/swagger-identity.json) [3](https://github.com/AdobeDocs/marketo-apis/blob/main/static/swagger-mapi.json) [4](https://github.com/AdobeDocs/marketo-apis/blob/main/static/swagger-user.json) |
| Mollie | Postman | 61 | 44 | 169 | 125 | 17 | [1](https://github.com/mollie/openapi/blob/main/specs.yaml) |
| Nager.Date | OpenAPI 3.1.1 | 6 | 6 | 6 | 0 | 0 | [1](https://date.nager.at/openapi/community-v4.json) |
| Neutrino API | OpenAPI 3.0.0 | 27 | 27 | 27 | 0 | 0 | [1](https://api.apis.guru/v2/specs/neutrinoapi.net/3.6.3/openapi.json) |
| Restb.ai | OpenAPI 3.0.3 | 4 | — | — | — | — | [1](https://github.com/restbai/sdk) |
| Rick and Morty | Postman | 8 | 8 | 8 | 0 | 0 | [1](https://rickandmortyapi.com/documentation) |
| Sendbird | OpenAPI 3.0.3 | 92 | 92 | 92 | 0 | 0 | [1](https://github.com/sendbird/sendbird-platform-sdk-java/blob/main/api/openapi.yaml) |
| SendGrid | OpenAPI 3.1.0 | 391 | 391 | 391 | 0 | 0 | [1](https://github.com/twilio/sendgrid-oai/tree/51a0dee5a218634f0775cdc589e3d728136674de/spec/json) |
| Spaceflight News | OpenAPI 3.0.3 | 7 | 7 | 7 | 0 | 0 | [1](https://api.spaceflightnewsapi.net/v4/schema/?format=json) |
| Stripe | OpenAPI 3.0.0 | 612 | 612 | 612 | 0 | 0 | [1](https://github.com/stripe/openapi/blob/master/openapi/spec3.json) |
| TheMealDB | HAR | 6 | 6 | 6 | 0 | 0 | [1](https://www.themealdb.com/api.php) |
| Trustpilot | OpenAPI 3.2.0 | 11 | 11 | 29 | 18 | 0 | [1](https://developers.trustpilot.com/business-units-api-%28public%29/) [2](https://developers.trustpilot.com/business-units-api/) [3](https://developers.trustpilot.com/service-reviews-api/) |
| uDA | OpenAPI 3.1.0 | 17 | 17 | 17 | 0 | 0 | [1](https://docs.urbandataanalytics.com/llms.txt) |
| **Total** | | **3,989** | **3,965** | **4,174** | **209** | **20** | |

Restb.ai contributes four local methods reconstructed from public examples. Its full catalog could not be verified and is excluded from the external totals. The references cover the linked products and versions. Their scope can differ from the selected input even when both documents come from the provider.

## Where the gaps come from

- **Mollie** uses a Postman collection with 62 entries and 61 routes. The public OpenAPI document has 169 operations, 44 shared with this SDK. Its 125 additional operations include Connect and Business Accounts. A separate strict build of the [OpenAPI source](https://github.com/mollie/openapi/blob/main/specs.yaml) (Git blob `6769ceed71bb1da9b001d223825bf211d3229cc3`) reached all 169 targets with a mock transport. The table still counts the Postman SDK. A separate response check replayed 97 successful JSON examples across 41 shared routes. With [dynamic DTO properties](COLLECTIONS.md#extra-response-fields) all 97 preserved the full response, including 145 occurrences of undeclared fields such as `settlementAmount`. The baseline that dropped undeclared fields preserved 56 examples in full. This check measures hydration using recorded responses. Reusing the DTO in a request includes extra properties by default. No live service was called. Of 44 common routes, 41 matched on verb, URL, Content-Type and JSON body using the collection examples. Subscription `times` is a string in two examples but an integer in OpenAPI. The mandate example uses `ideal`, outside the declared enum. Review the 17 local-only routes before replacing the collection. The collection's `List order refunds` request repeats the payment URL. The [deprecated order route](https://docs.mollie.com/reference/list-order-refunds-1) is listed separately.
- **Infobip** has 39 additional AI Agents operations, four Calls operations and two Context operations. Compare the two local person-specific paths with the new memories and summary paths before migrating callers. The 107 incoming webhook definitions are receiver contracts. They do not add client methods.
- **Trustpilot** covers 11 of 29 routes in Business Units, Public Business Units and Service Reviews. **Dog CEO** has 11 of the 19 routes in the server README. **Aplazame** lacks four campaign article operations. **Mailjet** lacks `GET /v3/REST/geostatistics` and `DELETE /v4/contacts/{contact_ID}`.
- **Floorfy** covers the 26 agency routes. The comparison also includes seven partner-only paths. Three paths occur in both guides and are counted once. Check the partner credentials separately.
- **eLife** still includes `GET /recommendations/{type}/{id}` from the pinned RAML. The newer reference no longer includes it.
- **commercetools** exposes all 834 calls in the main RAML. The four image uploads and the form POST for product projection search now dispatch. The separate OAuth document has four POSTs. The SDK's ability to authenticate is independent of exposing these as methods.

## Scope decisions before expanding the SDKs

The remaining rows of the CSV cover four commercetools OAuth operations, seven Marketo Data Ingestion operations, three TheMealDB premium v2 calls and one deprecated Mollie call. The main comparison uses the four Marketo Swagger documents, Nager.Date Community v4, TheMealDB v1 and the named product scopes above. No service credentials were used.

Catastro publishes `GET /ObtenerProvincias` on [two server bases](https://ovc.catastro.meh.es/OVCServWeb/OVCWcfCallejero/COVCCallejeroCodigos.svc/json/help). The local contract specifies the default Callejero base. uDA documents an [optional GET body](https://docs.urbandataanalytics.com/search-comparables-transactions-39251309e0.md) for the transactions search. The local contract omits the body. Both routes count as present with the stated limitations.

On refresh, first compare the old and new **source** inventories. Then check the generated [local SDKs](../ci/check-local-sdks.php) against the chosen contracts and review skipped operations, repaired inputs and affected callers. A successful regeneration alone cannot identify a missing source operation.
