<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Generator\Generation\PhpExecutableEmitter;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use SDKGenerator\Runtime\Transport\HttpResponse;
use SDKGenerator\Runtime\Transport\TransportInterface;

final class SeparateInputsTest extends TestCase
{
    private function files(): array
    {
        $contract = (new SpecificationNormalizer())->fromJson((string) file_get_contents(__DIR__ . '/fixtures/separate-inputs-openapi31.json'));
        return (new PhpExecutableEmitter('SeparateSdk', 'example/separate'))->emit($contract);
    }

    public function testLegacyOptionalNullableBodyProducesALoadableParameterClass(): void
    {
        $contract = (new SpecificationNormalizer())->fromJson((string) file_get_contents(__DIR__ . '/fixtures/separate-inputs-openapi31.json'));
        $files = (new PhpExecutableEmitter('LegacyNullableSdk', 'example/legacy-nullable', separateInputs: false))->emit($contract);
        eval(substr($files['src/PostParams/Things/ByQuery.php'], strlen('<?php')));
        $params = new \LegacyNullableSdk\PostParams\Things\ByQuery((object) ['on-behalf-of' => 'subuser', 'body' => null]);
        self::assertNull($params->body);
        self::assertSame('?string', (string) (new \ReflectionProperty($params, 'body'))->getType());
    }

    public function testSeparateInputsDescribeTheNewPublicApi(): void
    {
        $files = $this->files();
        self::assertArrayHasKey('src/Params/Query/V1/Customers/Get.php', $files);
        self::assertArrayHasKey('src/Headers/V3/Senders/Post.php', $files);
        self::assertArrayHasKey('src/DTOs/V3/Senders/Post.php', $files);
        self::assertArrayHasKey('src/DTOs/User.php', $files);
        self::assertArrayNotHasKey('src/DTOs/V1/Users/Post.php', $files);
        self::assertStringContainsString('\\SeparateSdk\\DTOs\\User $body', $files['src/Resources/V1/Users.php']);
        self::assertStringContainsString('extends \\SDKGenerator\\Runtime\\FormBody', $files['src/Bodies/Form/V1/Customers/Post.php']);
        self::assertStringContainsString('Omitted::Value', $files['src/Headers/V3/Senders/Post.php']);
        self::assertStringContainsString('body: $body, headers: $headers', $files['src/Resources/V3/Senders.php']);
        self::assertSame('^2.1.0', json_decode($files['composer.json'], true)['require']['sdk-generator/sdk-runtime']);
    }

    public function testSeparateInputsSendQueryFormHeadersAndExplicitJsonNull(): void
    {
        $files = $this->files();
        $autoload = static function (string $class) use ($files): void {
            if (str_starts_with($class, 'SeparateSdk\\')) {
                $path = 'src/' . str_replace('\\', '/', substr($class, strlen('SeparateSdk\\'))) . '.php';
                if (isset($files[$path])) { eval(substr($files[$path], strlen('<?php'))); }
            }
        };
        spl_autoload_register($autoload);
        try {
            $transport = new class implements TransportInterface {
                public array $calls = [];
                public function send(string $method, string $url, array $headers, ?string $body): HttpResponse
                {
                    $this->calls[] = compact('method', 'url', 'headers', 'body');
                    return new HttpResponse(204, '');
                }
            };
            $client = \SeparateSdk\Client::connect(Support\Cfg::make('https://example.test', transport: $transport));
            $query = new \SeparateSdk\Params\Query\V1\Customers\Get(email: 'a@b.com', limit: 20);
            self::assertSame(['email' => 'a@b.com', 'limit' => 20], $query->toArray());
            self::assertSame('email=a%40b.com&limit=20', (string) $query);
            self::assertSame([], (new \SeparateSdk\Params\Query\V1\Customers\Get())->toArray());
            self::assertSame(['email' => null], (new \SeparateSdk\Params\Query\V1\Customers\Get(email: null))->toArray());
            $client->resource(\SeparateSdk\Resources\V1\Customers::class)->get($query);
            $client->resource(\SeparateSdk\Resources\V1\Customers::class)->post(new \SeparateSdk\Bodies\Form\V1\Customers\Post(email: 'a@b.com', name: 'Ana'));
            $senders = $client->resource(\SeparateSdk\Resources\V3\Senders::class);
            $senders->post(headers: new \SeparateSdk\Headers\V3\Senders\Post(onBehalfOf: 'subuser1'));
            $senders->post(body: null);
            self::assertSame('https://example.test/v1/customers?email=a%40b.com&limit=20', $transport->calls[0]['url']);
            self::assertSame('email=a%40b.com&name=Ana', $transport->calls[1]['body']);
            self::assertSame('application/x-www-form-urlencoded', $transport->calls[1]['headers']['Content-Type']);
            self::assertSame('subuser1', $transport->calls[2]['headers']['on-behalf-of']);
            self::assertNull($transport->calls[2]['body']);
            self::assertSame('null', $transport->calls[3]['body']);
            self::assertSame('application/json', $transport->calls[3]['headers']['Content-Type']);
            $things = $client->resource(\SeparateSdk\Resources\Things::class);
            $things->postByQuery(
                identifier: 'abc',
                query: new \SeparateSdk\Params\Query\Things\ByQuery\Post(tags: ['a', 'b']),
                headers: new \SeparateSdk\Headers\Things\ByQuery\Post(onBehalfOf: 'subuser2'),
                cookies: new \SeparateSdk\Params\Cookie\Things\ByQuery\Post(session: 'sid'),
            );
            self::assertSame('https://example.test/things/abc?tags=a&tags=b', $transport->calls[4]['url']);
            self::assertSame('session=sid', $transport->calls[4]['headers']['Cookie']);
            self::assertSame('tags=a&tags=b', (string) new \SeparateSdk\Params\Query\Things\ByQuery\Post(tags: ['a', 'b']));
            self::assertNull($transport->calls[4]['body']);
            try {
                $things->postByQuery(identifier: 'abc');
                self::fail('A required header object must be supplied.');
            } catch (\InvalidArgumentException $exception) {
                self::assertSame('Required header parameters are absent.', $exception->getMessage());
            }
            $unionFiles = array_filter($files, static fn (string $source): bool => str_contains($source, 'protected const array MAP'));
            self::assertCount(1, $unionFiles);
            $unionSource = reset($unionFiles);
            preg_match('/namespace ([^;]+);/', $unionSource, $namespace);
            preg_match('/final class (\w+) extends/', $unionSource, $name);
            $union = $namespace[1] . '\\' . $name[1];
            $card = $union::fromValue((object) ['object' => 'card']);
            self::assertInstanceOf(\SeparateSdk\DTOs\Card::class, $card->matchedVariants()[0]);
            self::assertCount(2, $union::fromValue((object) [])->matchedVariants());
            self::assertSame('cus_123', $union::fromValue('cus_123')->matchedVariants()[0]);
            $configuration = new \SeparateSdk\Configuration();
            $configuration->baseUrl = 'https://example.test';
            $configuration->transport = $transport;
            \SeparateSdk\SeparateSDK::configure($configuration);
            \SeparateSdk\V3\Senders::post(headers: new \SeparateSdk\Headers\V3\Senders\Post(onBehalfOf: 'static-subuser'));
            \SeparateSdk\V3\Senders::post(body: null);
            self::assertNull($transport->calls[5]['body']);
            self::assertSame('static-subuser', $transport->calls[5]['headers']['on-behalf-of']);
            self::assertSame('null', $transport->calls[6]['body']);
            $user = new \SeparateSdk\DTOs\User();
            $user->name = 'Ana';
            $user->email = 'a@b.com';
            \SeparateSdk\V1\Users::post($user);
            \SeparateSdk\V1\Users::post(
                $user,
                query: new \SeparateSdk\Params\Query\V1\Users\Post(notify: true),
                headers: new \SeparateSdk\Headers\V1\Users\Post(XRequestId: 'alta-001'),
            );
            self::assertJsonStringEqualsJsonString('{"name":"Ana","email":"a@b.com"}', $transport->calls[7]['body']);
            self::assertSame('https://example.test/v1/users', $transport->calls[7]['url']);
            self::assertSame('https://example.test/v1/users?notify=true', $transport->calls[8]['url']);
            self::assertSame('alta-001', $transport->calls[8]['headers']['X-Request-Id']);
        } finally {
            spl_autoload_unregister($autoload);
        }
    }
}
