<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Generator\Compiler;
use SDKGenerator\Generator\Compiler\Source;
use SDKGenerator\Generator\Contract\{ApiContract, ModelDefinition, OperationDefinition, ParameterDefinition, PropertyDefinition, ResponseDefinition, SchemaDefinition, SchemaKind};
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use SDKGenerator\Generator\Tests\Support\FixtureClient;

/** Removing a route must not renumber the models used by unrelated resources. */
final class StableNamesTest extends TestCase
{
    public function testRemovingOrReorderingARepeatedRamlSchemaLeavesOtherResourcesIntact(): void
    {
        $first = self::route('recommendations', 'name');
        $second = self::route('metrics', 'name');
        $third = self::route('preprints', 'title');
        $before = self::package($first . $second . $third);
        $after = self::package($third . $second);
        self::assertArrayHasKey('src/Api/Recommendations/ByTypeApi.php', $before);
        self::assertArrayNotHasKey('src/Api/Recommendations/ByTypeApi.php', $after);
        self::assertArrayHasKey('src/Api/Preprints/ByTypeApi.php', $after);
        self::assertArrayHasKey('src/DTOs/Metrics/ByType/ById/Get/Snippet.php', $after);
        self::assertArrayHasKey('src/DTOs/Preprints/ByType/ById/Get/Snippet.php', $after);
        foreach ($after as $file => $source) {
            self::assertSame($before[$file] ?? null, $source, $file);
        }
    }

    public function testRemovingFirstRamlIncludeKeepsSharedTypesAndSeparateConstraints(): void
    {
        $route = static fn (string $file): string => <<<RAML
            /$file:
              get:
                responses:
                  200:
                    body:
                      application/json:
                        schema: !include $file.json

            RAML;
        $directory = sys_get_temp_dir() . '/raml-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $source = "$directory/api.raml";
        $format = ['title' => 'Format', 'type' => 'string', 'pattern' => '^[a-z]+$'];
        $files = ['annotations' => 'icon', 'articles' => 'image', 'users' => 'avatar', 'videos' => 'poster'];
        try {
            foreach ($files as $file => $field) {
                $media = match ($file) {
                    'annotations' => ['$ref' => '#/properties/format'],
                    'videos' => ['pattern' => '^[0-9]+$'] + $format,
                    default => $format,
                };
                $record = ['type' => 'object', 'title' => 'Picture', 'properties' => ['media' => $media]];
                file_put_contents("$directory/$file.json", json_encode([
                    'type' => 'object', 'properties' => ['format' => $format, $field => $record],
                ], JSON_THROW_ON_ERROR));
            }
            $rest = $route('articles') . $route('users') . $route('videos');
            $before = self::package($route('annotations') . $rest, $source);
            $after = self::package($rest, $source);
            self::assertArrayNotHasKey('src/Api/AnnotationsApi.php', $after);
            self::assertStringContainsString('^[a-z]+$', $before['src/DTOs/Picture.php']);
            self::assertStringContainsString('^[0-9]+$', $before['src/DTOs/Videos/Picture.php']);
            self::assertCount(2, preg_grep('~/Picture\.php$~', array_keys($before)));
            foreach ($after as $path => $file) {
                self::assertSame($before[$path] ?? null, $file, $path);
            }
        } finally {
            foreach (array_keys($files) as $file) {
                unlink("$directory/$file.json");
            }
            rmdir($directory);
        }
    }

    public function testMergedRecordsStayAtTheRootAndOtherShapesFollowTheirParents(): void
    {
        $spec = ['openapi' => '3.1.0', 'info' => ['title' => 'Messages', 'version' => '1']];
        foreach (['sms' => 'code', 'email' => 'sent', 'mms' => 'id', 'zalo' => 'id'] as $channel => $field) {
            $prefix = hash('sha256', $channel) . '.';
            $spec['components']['schemas'][$prefix . 'Status'] = [
                'type' => 'object', 'properties' => [$field => ['type' => 'integer']],
            ];
            $spec['components']['schemas'][$channel . '.Message'] = [
                'type' => 'object', 'properties' => ['status' => ['$ref' => '#/components/schemas/' . $prefix . 'Status']],
            ];
            $spec['paths']["/$channel/v1/reports"]['get']['responses'][200] = [
                'description' => 'report',
                'content' => ['application/json' => ['schema' => ['$ref' => "#/components/schemas/$channel.Message"]]],
            ];
        }
        $compile = static fn (array $source): array => iterator_to_array((new Compiler('Example\Messages', 'example/messages'))
            ->files((new SpecificationNormalizer())->fromDocument($source)));
        $before = $compile($spec);
        self::assertArrayHasKey('src/DTOs/Sms/Message/Status.php', $before);
        self::assertArrayHasKey('src/DTOs/Email/Message/Status.php', $before);
        self::assertArrayHasKey('src/DTOs/Status.php', $before);
        self::assertArrayNotHasKey('src/DTOs/Status2.php', $before);
        foreach (['Mms', 'Zalo'] as $owner) {
            self::assertStringContainsString('use \Example\Messages\DTOs\Status;', $before["src/DTOs/$owner/Message.php"]);
        }
        unset($spec['paths']['/sms/v1/reports'], $spec['components']['schemas']['sms.Message'],
            $spec['components']['schemas'][hash('sha256', 'sms') . '.Status']);
        foreach ($compile($spec) as $path => $file) {
            if (str_starts_with($path, 'src/DTOs/')) {
                self::assertSame($before[$path] ?? null, $file, $path);
            }
        }
    }

    public function testRemovingFirstOperationKeepsBundledRecordsAndCollections(): void
    {
        $spec = ['openapi' => '3.1.0', 'info' => ['title' => 'Calls', 'version' => '1']];
        foreach (['calls' => 'RecordingMetadata', 'video' => 'RecordingPage'] as $route => $owner) {
            $prefix = hash('sha256', $route) . '.';
            $spec['components']['schemas'][$prefix . 'Recording'] = [
                'type' => 'object', 'properties' => [$route => ['type' => 'string']],
            ];
            $spec['components']['schemas'][$prefix . $owner] = [
                'type' => 'object', 'properties' => ['items' => [
                    'type' => 'array', 'items' => ['$ref' => '#/components/schemas/' . $prefix . 'Recording'],
                ]],
            ];
            $response = ['description' => 'recordings', 'content' => ['application/json' => [
                'schema' => ['$ref' => '#/components/schemas/' . $prefix . $owner],
            ]]];
            $spec['paths']["/$route/recordings"] = array_fill_keys(['get', 'delete'], ['responses' => [200 => $response]]);
        }
        $before = self::generate($spec);
        unset($spec['paths']['/calls/recordings']['get']);
        $after = self::generate($spec);
        self::assertArrayHasKey('src/DTOs/RecordingMetadata/Recording.php', $after);
        foreach ($before as $path => $file) {
            if (str_starts_with($path, 'src/DTOs/') || str_starts_with($path, 'src/Collections/')) {
                self::assertSame($file, $after[$path] ?? null, $path);
            }
        }
    }

    public function testResourceNamesSurviveRemovingTheOtherRouteAndReuseIdenticalRootRecords(): void
    {
        $spec = ['openapi' => '3.1.0', 'info' => ['title' => 'Directory', 'version' => '1']];
        $error = ['type' => 'object', 'properties' => ['code' => ['type' => 'integer']]];
        $spec['components']['schemas']['Failure'] = $error;
        foreach (['companies', 'persons'] as $name) {
            $prefix = hash('sha256', $name) . '.';
            $spec['components']['schemas'][$prefix . 'Failure'] = $error;
            $spec['components']['schemas'][$prefix . 'Result'] = ['type' => 'object', 'properties' => [
                $name => ['type' => 'integer'], 'error' => ['$ref' => '#/components/schemas/' . $prefix . 'Failure'],
            ]];
            $spec['paths']["/people/2/$name/batch"]['post']['responses'][200] = [
                'description' => 'result', 'content' => ['application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/' . $prefix . 'Result'],
                ]],
            ];
        }
        $before = self::generate($spec);
        unset($spec['paths']['/people/2/companies/batch']);
        $after = self::generate($spec);
        $file = 'src/DTOs/People/Persons/Result.php';
        self::assertArrayHasKey('src/DTOs/People/Companies/Result.php', $before);
        self::assertSame($before[$file], $after[$file]);
        self::assertSame(['src/DTOs/Failure.php'], array_values(preg_grep('~/Failure\.php$~', array_keys($before))));
    }

    public function testStandaloneSchemaSurvivesAConflictingChildEvenWithoutAnOperation(): void
    {
        $standalone = hash('sha256', 'common') . '.RequestError';
        $child = hash('sha256', 'platform') . '.RequestError';
        $files = self::generate([
            'openapi' => '3.1.0', 'info' => ['title' => 'Errors', 'version' => '1'],
            'components' => ['schemas' => [
                $standalone => ['type' => 'object', 'properties' => ['code' => ['type' => 'integer']]],
                $child => ['type' => 'object', 'properties' => ['message' => ['type' => 'string']]],
                'PlatformError' => ['type' => 'object', 'properties' => [
                    'error' => ['$ref' => '#/components/schemas/' . $child],
                ]],
            ]],
            'paths' => ['/platform' => ['get' => ['responses' => [400 => [
                'description' => 'error',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/PlatformError']]],
            ], 204 => ['description' => 'ok']]]]],
        ]);
        self::assertStringContainsString('public int $code;', $files['src/DTOs/RequestError.php']);
        self::assertStringContainsString('public string $message;', $files['src/DTOs/PlatformError/RequestError.php']);
    }

    public function testFormatsShareEqualBodiesAndKeepDistinctInlineTypes(): void
    {
        $record = static fn (string $field): array => ['schema' => [
            'type' => 'object', 'properties' => [$field => ['type' => 'string']],
        ]];
        $contract = (new SpecificationNormalizer())->fromDocument([
            'openapi' => '3.1.0', 'info' => ['title' => 'Orders', 'version' => '1'],
            'paths' => ['/orders' => ['post' => [
                'requestBody' => ['content' => ['application/json' => $record('id'), 'application/xml' => $record('code')]],
                'responses' => [200 => ['description' => 'ok', 'content' => [
                    'application/json' => $record('id'), 'application/xml' => $record('id'),
                ]]],
            ]]],
        ]);
        $files = iterator_to_array((new Compiler('Example\Orders', 'example/orders'))->files($contract));
        self::assertEqualsCanonicalizing([
            'src/DTOs/Orders/Post.php', 'src/DTOs/Orders/Post/Xml.php', 'src/DTOs/Orders/Post/Response200.php',
        ], preg_grep('~^src/DTOs/~', array_keys($files)));
    }

    public function testNamedSchemasKeepTheirHierarchyAndInlineRecordsFollowTheRoute(): void
    {
        $content = static fn (array $schema): array => ['content' => ['application/json' => ['schema' => $schema]]];
        $order = $content(['$ref' => '#/components/schemas/shop.sales__Order']);
        $item = ['type' => 'object', 'properties' => ['sku' => ['type' => 'string']]];
        $write = [
            'requestBody' => $content(['type' => 'object', 'properties' => ['item' => $item]]),
            'responses' => [200 => ['description' => 'ok'] + $content($item)],
        ];
        $contract = (new SpecificationNormalizer())->fromDocument([
            'openapi' => '3.1.0', 'info' => ['title' => 'Shop', 'version' => '1'],
            'components' => ['schemas' => ['shop.sales__Order' => $item]],
            'paths' => [
                '/orders' => ['get' => ['responses' => [200 => ['description' => 'ok'] + $order]]],
                '/archive' => ['post' => ['requestBody' => $order, 'responses' => [204 => ['description' => 'ok']]]],
                '/v1/orders/{id}' => [
                    'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
                    'put' => $write,
                    'patch' => $write,
                ],
            ],
        ]);
        $files = iterator_to_array((new Compiler('Example\Shop', 'example/shop'))->files($contract));
        $dtos = preg_grep('~^src/DTOs/~', array_keys($files));
        self::assertEqualsCanonicalizing([
            'src/DTOs/Shop/Sales/Order.php',
            'src/DTOs/V1/Orders/ById/Put.php',
            'src/DTOs/V1/Orders/ById/Put/Item.php',
            'src/DTOs/V1/Orders/ById/Put/Response200.php',
            'src/DTOs/V1/Orders/ById/Patch.php',
            'src/DTOs/V1/Orders/ById/Patch/Item.php',
            'src/DTOs/V1/Orders/ById/Patch/Response200.php',
        ], $dtos);
        foreach (['Orders', 'Archive'] as $resource) {
            self::assertStringContainsString('use \Example\Shop\DTOs\Shop\Sales\Order;', $files["src/Api/{$resource}Api.php"]);
        }
    }

    public function testSchemaSegmentsSurvivePointerDecodingAndMergedContractPrefixes(): void
    {
        $item = ['type' => 'object', 'properties' => ['id' => ['type' => 'string']]];
        $contract = (new SpecificationNormalizer())->fromDocument([
            'openapi' => '3.1.0', 'info' => ['title' => 'Example', 'version' => '1'],
            'components' => ['schemas' => [
                'lo/que/sea/SetupIntents' => $item,
                'MarketAnalyticsApiapi__schema__ranges__DateRangeSchema__1' => $item,
                'ApiTypesV1' => $item,
            ]],
            'paths' => ['/intents' => ['get' => ['responses' => [
                200 => ['description' => 'ok', 'content' => ['application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/lo~1que~1sea~1SetupIntents'],
                ]]],
            ]]]],
        ]);
        $files = iterator_to_array((new Compiler('Example\Shop', 'example/shop'))->files($contract));
        self::assertArrayHasKey('src/DTOs/ApiTypesV1.php', $files);
        self::assertArrayHasKey('src/DTOs/MarketAnalyticsApi/Ranges/DateRangeSchema1.php', $files);
        self::assertArrayHasKey('src/DTOs/Lo/Que/Sea/SetupIntents.php', $files);
        self::assertStringContainsString('use \Example\Shop\DTOs\Lo\Que\Sea\SetupIntents;', $files['src/Api/IntentsApi.php']);
    }

    public function testRoutesOwnTheirParametersAndShareOnlyTheSamePath(): void
    {
        $channel = new SchemaDefinition(SchemaKind::String, enumValues: ['group', 'open']);
        $operation = static fn (string $verb, string $name, bool $required): OperationDefinition =>
            new OperationDefinition($name, $verb, '/channels/{channel_type}/{url}', [
                new ParameterDefinition('channel_type', 'path', clone $channel, true),
                new ParameterDefinition('url', 'path', new SchemaDefinition(SchemaKind::String), true, annotations: ['description' => $verb]),
                new ParameterDefinition('mode', 'query', clone $channel, $required),
                new ParameterDefinition('X-Channel', 'header', clone $channel, true),
            ], null, [new ResponseDefinition('204', null, null)]);
        $contract = new ApiContract('Shop', [], [], [
            $operation('GET', 'read', false),
            $operation('POST', 'send', false),
            $operation('PATCH', 'edit', true),
        ]);
        $files = iterator_to_array((new Compiler('Example\Shop', 'example/shop'))->files($contract));
        $api = $files['src/Api/Channels/ByChannelTypeApi.php'];
        $route = 'Channels/ByChannelType/ByUrl';
        self::assertSame(3, substr_count($api, 'ByUrl $path'));
        self::assertCount(1, preg_grep('~^src/Path/~', array_keys($files)));
        self::assertStringNotContainsString('Required', $files["src/Path/$route.php"]);
        foreach (['Get', 'Post', 'Patch'] as $verb) {
            self::assertArrayHasKey("src/Headers/$route/$verb.php", $files);
            self::assertArrayHasKey("src/Query/$route/$verb.php", $files);
        }
        self::assertStringNotContainsString('Required', $files["src/Query/$route/Get.php"]);
        self::assertStringContainsString('Required', $files["src/Query/$route/Patch.php"]);
    }

    public function testPathLimitsAreSpecificToTheVerbAndIsolatedFromOtherRoutes(): void
    {
        $op = static fn (string $verb, string $resource, int $min): OperationDefinition =>
            new OperationDefinition($verb . $resource, $verb, "/v1/$resource/{id}", [
                new ParameterDefinition('id', 'path', new SchemaDefinition(SchemaKind::String, validation: ['minLength' => $min]), true),
            ], null, [new ResponseDefinition('204', null, null)]);
        $ops = [$op('GET', 'photos', 1), $op('GET', 'videos', 1), $op('PUT', 'videos', 2)];
        $compiler = new Compiler('Example\Shop', 'example/shop');
        $compile = static fn (array $ops): array =>
            iterator_to_array($compiler->files(new ApiContract('Shop', [], [], $ops)));
        $full = $compile($ops);
        self::assertStringContainsString('Length(min: 1)', $full['src/Path/V1/Photos/ById.php']);
        self::assertStringContainsString('Length(min: 1)', $full['src/Path/V1/Videos/ById/Get.php']);
        self::assertStringContainsString('Length(min: 2)', $full['src/Path/V1/Videos/ById/Put.php']);
        foreach ($compile([$ops[1], $ops[2]]) as $file => $source) {
            self::assertSame($source, $full[$file], $file);
        }
    }

    public function testInlineEnumIdentityUsesFieldTypeAndValuesAcrossScalarsAndLists(): void
    {
        $mode = new SchemaDefinition(SchemaKind::String, enumValues: ['always', 'never']);
        $list = new SchemaDefinition(SchemaKind::Array, items: clone $mode);
        $get = static fn (string $name, string $field, SchemaDefinition $type): OperationDefinition =>
            new OperationDefinition($name, 'GET', '/' . $name,
                [new ParameterDefinition($field, 'query', $type, false)],
                null, [new ResponseDefinition('204', null, null)]);
        $tax = $get('tax', 'include_tax', $mode);
        $first = $get('first', 'allow_redirects', $list);
        $second = $get('second', 'allow_redirects', $list);
        $scalar = $get('single', 'allow_redirects',
            new SchemaDefinition(SchemaKind::String, enumValues: ['never', 'always']));
        $compiler = new Compiler('Example\Shop', 'example/shop');
        $settings = new ModelDefinition('Settings', new SchemaDefinition(SchemaKind::Object, properties: [
            new PropertyDefinition('allow_redirects', clone $mode, false),
        ]));
        $compile = static fn (array $ops, array $models = []): array =>
            iterator_to_array($compiler->files(new ApiContract('Shop', [], $models, $ops)));

        $full = $compile([$tax, $first, $second, $scalar], [$settings]);
        $reverse = $compile([$scalar, $second, $first, $tax], [$settings]);
        self::assertArrayHasKey('src/Enums/SettingsAllowRedirects.php', $full);
        foreach ($full as $path => $source) {
            if (str_starts_with($path, 'src/Enums/')) {
                self::assertSame($source, $reverse[$path], $path);
            }
        }
        $enums = preg_grep('~^src/Enums/~', array_keys($full));
        self::assertCount(2, $enums);
        self::assertArrayHasKey('src/Enums/Tax/Get/QueryIncludeTax.php', $full);
        self::assertArrayHasKey('src/Collections/First/Get/Query/AllowRedirects.php', $full);
        self::assertCount(1, preg_grep('~^src/Collections/~', array_keys($full)));
        FixtureClient::loadFiles('Example\Shop', $full);
        $mode = new \ReflectionProperty(\Example\Shop\Query\Single\Get::class, 'allow_redirects');
        $enum = (string) $mode->getType();
        $list = new \Example\Shop\Collections\First\Get\Query\AllowRedirects([$enum::Always]);
        self::assertSame($enum::Always, $list[0]);

        $numbers = $get('numbers', 'allow_redirects', new SchemaDefinition(SchemaKind::Integer, enumValues: [0, 1]));
        $strings = $get('strings', 'allow_redirects', new SchemaDefinition(SchemaKind::String, enumValues: ['0', '1']));
        $different = $compile([$numbers, $strings]);
        self::assertCount(2, preg_grep('~^src/Enums/~', array_keys($different)));
    }

    public function testOnlyDeclaredComponentsCanSupplyAParentName(): void
    {
        $mode = ['type' => 'string', 'enum' => ['live', 'test']];
        $record = static fn (string $field): array => ['type' => 'object', 'properties' => [$field => $mode]];
        $compile = static function (array $schemas): array {
            $contract = (new SpecificationNormalizer())->fromDocument([
                'openapi' => '3.1.0', 'info' => ['title' => 'Shop', 'version' => '1'],
                'components' => ['schemas' => $schemas],
                'paths' => ['/payments' => ['get' => ['responses' => [204 => ['description' => 'ok']]]]],
            ]);
            return iterator_to_array((new Compiler('Example\Shop', 'example/shop'))->files($contract));
        };

        // A field named paymentMode is not a declaration of PaymentMode.
        $inline = $compile(['Order' => $record('paymentMode'), 'Payment' => $record('mode'), 'Account' => $record('Mode')]);
        self::assertArrayHasKey('src/Enums/OrderPaymentMode.php', $inline);
        self::assertArrayHasKey('src/Enums/PaymentMode.php', $inline);
        self::assertArrayHasKey('src/Enums/AccountMode.php', $inline);

        $schemas = [
            'AddressType' => $mode, 'EmailType' => $mode, 'OtherType' => $mode,
            'Address' => $record('type'), 'Email' => $record('type'),
            'Phone' => $record('type'),
        ];
        $schemas['Phone']['properties']['type'] = ['$ref' => '#/components/schemas/OtherType'];
        foreach ([$schemas, array_reverse($schemas)] as $models) {
            $files = $compile($models);
            self::assertCount(3, preg_grep('~^src/Enums/~', array_keys($files)));
            self::assertStringContainsString('public AddressType $type;', $files['src/DTOs/Address.php']);
            self::assertStringContainsString('public EmailType $type;', $files['src/DTOs/Email.php']);
            self::assertStringContainsString('public OtherType $type;', $files['src/DTOs/Phone.php']);
        }
    }

    public function testRemovingEitherPostPreservesItsNeighboursEnumsAndSharedReferences(): void
    {
        $post = static fn (array $values): array => ['post' => [
            'requestBody' => ['content' => ['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => [
                    'usage' => ['type' => 'string', 'enum' => $values],
                    'currency' => ['$ref' => '#/components/schemas/Currency'],
                ],
            ]]]],
            'responses' => [204 => ['description' => 'ok']],
        ]];
        $routes = [
            '/v1/setup_intents' => $post(['off_session', 'on_session']),
            '/v1/sources' => $post(['reusable', 'single_use']),
        ];
        $compile = static function (array $paths): array {
            $contract = (new SpecificationNormalizer())->fromDocument([
                'openapi' => '3.1.0', 'info' => ['title' => 'Example', 'version' => '1'],
                'components' => ['schemas' => ['Currency' => ['type' => 'string', 'enum' => ['eur', 'usd']]]],
                'paths' => $paths,
            ]);
            return iterator_to_array((new Compiler('Example\Shop', 'example/shop'))->files($contract));
        };

        $full = $compile($routes);
        self::assertCount(3, preg_grep('~^src/Enums/~', array_keys($full)));
        foreach (['/v1/setup_intents' => 'SetupIntents', '/v1/sources' => 'Sources'] as $path => $parent) {
            $alone = $compile([$path => $routes[$path]]);
            foreach (['src/Enums/Currency.php', "src/Enums/V1/$parent/PostUsage.php", "src/DTOs/V1/$parent/Post.php"] as $file) {
                self::assertSame($full[$file], $alone[$file], $file);
            }
        }
    }

    public function testRemovingV1FromTheDocumentLeavesV2AndOtherFiltersUnchanged(): void
    {
        $filter = static fn (string $name, array $values): array => [
            'name' => $name, 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => $values],
        ];
        $route = static fn (array ...$parameters): array => ['post' => [
            'parameters' => $parameters,
            'responses' => [204 => ['description' => 'ok']],
        ]];
        $order = $filter('order', ['asc', 'desc']);
        $search = $route($order, $filter('order_by', ['price', 'bedrooms']));
        $alerts = $route($filter('order_by', ['alert_date', 'alert_id']));
        $doc = [
            'openapi' => '3.1.0', 'info' => ['title' => 'Properties', 'version' => '1'],
            'paths' => [
                '/api/v1/properties/search' => $search,
                '/api/v2/properties/search' => $search,
                '/api/v1/alerts/search' => $alerts,
                '/api/v1/alerts/feed' => $alerts,
            ],
        ];
        $full = self::generate($doc);
        unset($doc['paths']['/api/v1/properties/search']);
        $reduced = self::generate($doc);
        self::assertArrayNotHasKey('src/Api/Api/V1/Properties/SearchApi.php', $reduced);
        self::assertArrayHasKey('src/Query/Api/V2/Properties/Search/Post.php', $reduced);
        foreach ($reduced as $file => $code) {
            self::assertSame($full[$file] ?? null, $code, $file);
        }
    }

    public function testRemovingAQueryOwnerPreservesSharedFiltersAndNamedListParameters(): void
    {
        $filter = ['name' => 'order', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['asc', 'desc']]];
        $include = ['name' => 'include', 'in' => 'query', 'schema' => [
            'type' => 'array', 'items' => ['type' => 'string', 'enum' => ['signed_url']],
        ]];
        $route = static fn (array ...$params): array => ['get' => [
            'parameters' => $params, 'responses' => [204 => ['description' => 'ok']],
        ]];
        $ref = ['$ref' => '#/components/parameters/JobFields'];
        $pages = $route($filter, ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer']]);
        $spec = [
            'openapi' => '3.1.0', 'info' => ['title' => 'News', 'version' => '1'],
            'components' => ['parameters' => ['JobFields' => $include]],
            'paths' => [
                '/articles' => $route($filter, $ref), '/blogs' => $pages, '/reports' => $pages,
                '/jobs' => $route($ref),
            ],
        ];
        $compile = static fn (array $doc): array => iterator_to_array(
            (new Compiler('Example\News', 'example/news'))->files((new SpecificationNormalizer())->fromDocument($doc))
        );
        $before = $compile($spec);
        unset($spec['paths']['/articles']);
        $after = $compile($spec);
        unset($spec['paths']['/blogs']);
        $last = $compile($spec);
        foreach (['Reports/Get/QueryOrder', 'JobFieldsIncludeModel'] as $name) {
            $file = 'src/Enums/' . $name . '.php';
            self::assertSame($before[$file], $after[$file]);
            self::assertSame($before[$file], $last[$file]);
        }
    }

    public function testAParentAndFieldCannotRepurposeAnExistingChoice(): void
    {
        $enum = static fn (string ...$values): array => ['type' => 'string', 'enum' => $values];
        $record = static fn (string $field, array $type): array => ['type' => 'object', 'properties' => [$field => $type]];
        $schemas = [
            'Source' => $record('type', $enum('card', 'cash')),
            'Transfer' => $record('source_type', $enum('bank_account', 'card')),
            'Payout' => $record('source_type', $enum('bank_account', 'card')),
            'Article.v1.List' => ['title' => 'List'] + $record('prefix', $enum('bullet', 'number')),
            'Article.v2.List' => ['title' => 'List'] + $record('prefix', $enum('bullet', 'number')),
        ];
        foreach ([$schemas, array_diff_key($schemas, ['Payout' => true, 'Article.v1.List' => true])] as $models) {
            $contract = (new SpecificationNormalizer())->fromDocument([
                'openapi' => '3.1.0', 'info' => ['title' => 'Pay', 'version' => '1'],
                'components' => ['schemas' => $models],
                'paths' => ['/payments' => ['get' => ['responses' => [204 => ['description' => 'ok']]]]],
            ]);
            $files = iterator_to_array((new Compiler('Example\Pay', 'example/pay'))->files($contract));
            self::assertCount(3, preg_grep('~^src/Enums/~', array_keys($files)));
            self::assertStringContainsString('case Cash', $files['src/Enums/Source/Type.php']);
            self::assertStringContainsString('case BankAccount', $files['src/Enums/SourceType.php']);
            self::assertStringContainsString('public SourceType $source_type;', $files['src/DTOs/Transfer.php']);
            self::assertArrayHasKey('src/Enums/ListPrefix.php', $files);
        }
    }

    public function testRemovingBothWritersDoesNotRepurposeTheReadersEnum(): void
    {
        $record = static fn (string $field, array $schema): array =>
            ['type' => 'object', 'properties' => [$field => $schema]];
        $body = $record('source_type', ['type' => 'string', 'enum' => ['bank_account', 'card']]);
        $write = ['post' => [
            'requestBody' => ['content' => ['application/json' => ['schema' => $body]]],
            'responses' => [204 => ['description' => 'ok']],
        ]];
        $doc = [
            'openapi' => '3.1.0', 'info' => ['title' => 'Pay', 'version' => '1'],
            'components' => ['schemas' => [
                'Source' => $record('type', ['type' => 'string', 'enum' => ['cash', 'card']]),
                'Transfer' => $record('source_type', ['type' => 'string']),
            ]],
            'paths' => [
                '/sources' => ['get' => ['responses' => [204 => ['description' => 'ok']]]],
                '/transfers' => $write, '/payouts' => $write,
            ],
        ];
        $before = self::generate($doc);
        unset($doc['paths']['/transfers'], $doc['paths']['/payouts']);
        $after = self::generate($doc);
        self::assertStringContainsString('case BankAccount', $before['src/Enums/SourceType.php']);
        self::assertArrayNotHasKey('src/Enums/SourceType.php', $after);
        foreach (['src/DTOs/Source.php', 'src/Enums/Source/Type.php'] as $path) {
            self::assertSame($before[$path], $after[$path]);
        }
    }

    public function testBundledEnumsFollowTheirDeclaringModelsWhenARouteDisappears(): void
    {
        $doc = ['openapi' => '3.1.0', 'info' => ['title' => 'Messages', 'version' => '1']];
        foreach (['Report' => ['sms', 'push'], 'Message' => ['sms', 'email']] as $name => $values) {
            $id = hash('sha256', $name) . '.Channel';
            $doc['components']['schemas'][$id] = ['type' => 'string', 'enum' => $values];
            $doc['components']['schemas'][$name] = [
                'type' => 'object', 'properties' => ['channel' => ['$ref' => '#/components/schemas/' . $id]],
            ];
            $doc['paths']['/' . strtolower($name)]['get']['responses'][200] = [
                'description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => "#/components/schemas/$name"]]],
            ];
        }
        $doc['paths']['/logs'] = $doc['paths']['/report'];
        $before = self::generate($doc);
        unset($doc['paths']['/logs']);
        $after = self::generate($doc);
        foreach (['Report', 'Message'] as $name) {
            foreach (["src/Enums/$name/Channel.php", "src/DTOs/$name.php"] as $path) {
                self::assertSame($before[$path], $after[$path]);
            }
        }
    }

    /** @return array<string,string> */
    private static function generate(array $document): array
    {
        $api = (new SpecificationNormalizer())->fromJson(json_encode($document, JSON_THROW_ON_ERROR));
        return iterator_to_array((new Compiler('Example\Shop', 'example/shop'))->files($api));
    }

    private static function route(string $path, string $field): string
    {
        return <<<RAML
            /$path/{type}/{id}:
              uriParameters:
                type: string
                id: string
              get:
                responses:
                  200:
                    body:
                      application/json:
                        type: |
                          {"type":"object","properties":{"a":{"title":"Snippet","type":"object","properties":{"$field":{"type":"string"}}},"b":{"\$ref":"#/properties/a"}}}

            RAML;
    }

    /** @return array<string,string> */
    private static function package(string $paths, ?string $file = null): array
    {
        $raml = "#%RAML 1.0\ntitle: Journal\nbaseUri: https://journal.example\n$paths";
        $document = (new Source())->decode($raml, $file);
        $api = (new SpecificationNormalizer())->fromDocument($document);
        return iterator_to_array((new Compiler('Example\Journal', 'example/journal'))->files($api));
    }
}
