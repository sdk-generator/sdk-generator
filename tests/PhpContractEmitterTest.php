<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Contract\ApiContract;
use SDKGenerator\Generator\Generation\PhpContractEmitter;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PhpContractEmitterTest extends TestCase
{
    private function contract(string $format = 'accounts-swagger2.json'): ApiContract
    {
        $json = file_get_contents(__DIR__ . '/fixtures/' . $format);
        self::assertIsString($json);
        return (new SpecificationNormalizer())->fromJson($json);
    }

    /** @return array<string, string> */
    private function generated(string $format = 'accounts-swagger2.json'): array
    {
        return (new PhpContractEmitter('Example\\AccountsSdk', 'example/accounts-sdk'))
            ->emit($this->contract($format));
    }

    public function testThreeInputFormatsGenerateByteIdenticalPHPFiles(): void
    {
        $swagger = $this->generated();
        self::assertSame($swagger, $this->generated('accounts-openapi30.json'));
        self::assertSame($swagger, $this->generated('accounts-openapi31.json'));
        self::assertSame($swagger, $this->generated()); // Repeated runs deterministic.
        self::assertSame([
            'composer.json',
            'src/DTOs/NewUser.php',
            'src/DTOs/Profile.php',
            'src/DTOs/User.php',
            'src/Enums/RoleEnum.php',
        ], array_keys($swagger));
    }

    public function testGeneratedDTOsHaveNativeTypesAndRetainWireNames(): void
    {
        $files = $this->generated();
        $user = $files['src/DTOs/User.php'];
        self::assertStringContainsString('extends \\SDKGenerator\\Runtime\\DTO', $user);
        self::assertStringContainsString(
            'extends \\SDKGenerator\\Runtime\\DTO',
            $files['src/DTOs/NewUser.php'],
        );
        self::assertStringContainsString(
            'extends \\SDKGenerator\\Runtime\\DTO',
            $files['src/DTOs/Profile.php'],
        );
        self::assertStringContainsString('public int $id;', $user);
        self::assertStringContainsString('public string $name;', $user);
        self::assertStringContainsString('public ?string $nickname;', $user);
        self::assertStringContainsString('public \\Example\\AccountsSdk\\DTOs\\Profile $profile;', $user);
        self::assertStringContainsString('public \\Example\\AccountsSdk\\Enums\\RoleEnum $role;', $user);
        self::assertStringContainsString('public \\TypedArray\\StringArray $labels;', $user);
        self::assertArrayNotHasKey('src/Collections/StringCollection.php', $files, 'a list of strings without rules is the library class');
        self::assertStringNotContainsString('= null;', $user);
        self::assertStringContainsString("case Admin = 'admin';", $files['src/Enums/RoleEnum.php']);
        self::assertStringContainsString("case Viewer = 'viewer';", $files['src/Enums/RoleEnum.php']);
    }

    public function testEndpointsAreTypedResourceMethodsWithTheirRoutes(): void
    {
        // The contract emitter writes the models; each endpoint is a typed method of its resource, with its route beside it.
        $files = (new \SDKGenerator\Generator\Generation\PhpExecutableEmitter('Example\\AccountsSdk', 'example/accounts-sdk'))
            ->emit($this->contract('accounts-swagger2.json'));
        $users = $files['src/Resources/Users.php'];
        self::assertStringContainsString(
            'public function getById(int $id, ?\\Example\\AccountsSdk\\Params\\Query\\Users\\ById\\Get $query = null): \\Example\\AccountsSdk\\DTOs\\User',
            $users,
        );
        self::assertStringContainsString(
            'public function post(\\Example\\AccountsSdk\\DTOs\\NewUser $body): \\Example\\AccountsSdk\\DTOs\\User',
            $users,
        );
        self::assertStringContainsString("'method' => 'GET'", $users);
        self::assertStringContainsString("'method' => 'POST'", $users);
        self::assertStringContainsString("'path' => '/users/{id}'", $users);
        self::assertStringContainsString('201', $users);
        self::assertSame([], array_filter(array_keys($files), static fn (string $path): bool => str_starts_with($path, 'src/Api/')));
    }

    public function testGeneratedComposerMetadataIsInstallableLibraryMetadata(): void
    {
        $data = json_decode($this->generated()['composer.json'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('example/accounts-sdk', $data['name']);
        self::assertSame('^8.4', $data['require']['php']);
        self::assertSame(\SDKGenerator\Generator\Generation\PhpContractEmitter::RUNTIME_CONSTRAINT, $data['require']['sdk-generator/sdk-runtime']);
        self::assertSame('src/', $data['autoload']['psr-4']['Example\\AccountsSdk\\']);
        self::assertArrayNotHasKey('version', $data);
    }

    public function testAllGeneratedPHPFilesPassNativeSyntaxCheck(): void
    {
        foreach ($this->generated() as $relative => $source) {
            if (!str_ends_with($relative, '.php')) {
                continue;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'sdk-php-');
            self::assertNotFalse($tmp);
            try {
                self::assertNotFalse(file_put_contents($tmp, $source));
                $output = [];
                $exit = 0;
                exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $output, $exit);
                self::assertSame(0, $exit, $relative . ': ' . implode("\n", $output));
            } finally {
                unlink($tmp);
            }
        }
    }

    public function testGeneratedDTOCanSerializeNestedValuesAndDistinguishAbsentFromNull(): void
    {
        $files = $this->generated();
        // Load only the PHP classes this smoke test needs (no HTTP runtime).
        foreach ([
            'src/Enums/RoleEnum.php',
            'src/DTOs/Profile.php',
            'src/DTOs/User.php',
        ] as $path) {
            eval(substr($files[$path], strlen('<?php')));
        }

        $profileClass = 'Example\\AccountsSdk\\DTOs\\Profile';
        $userClass = 'Example\\AccountsSdk\\DTOs\\User';
        $roleEnum = 'Example\\AccountsSdk\\Enums\\RoleEnum';

        $profile = new $profileClass();
        $profile->city = 'Madrid';
        $profile->visits = 3;

        $user = new $userClass();
        $user->id = 42;
        $user->name = 'Ada';
        $user->profile = $profile;
        $user->role = $roleEnum::Admin;

        $json = json_encode($user, JSON_THROW_ON_ERROR);
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(42, $data['id']);
        self::assertSame('admin', $data['role']);
        self::assertSame('Madrid', $data['profile']['city']);
        self::assertArrayNotHasKey('nickname', $data);
        self::assertArrayNotHasKey('labels', $data);

        $user->nickname = null;
        $data = json_decode(json_encode($user, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('nickname', $data);
        self::assertNull($data['nickname']);
    }

    public function testSharedInputOutputModelStaysNeutralDto(): void
    {
        $raw = json_decode(
            (string) file_get_contents(__DIR__ . '/fixtures/accounts-openapi30.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $raw['paths']['/users']['post']['requestBody']['content']['application/json']['schema']['$ref']
            = '#/components/schemas/User';
        $modified = (new SpecificationNormalizer())->fromJson(json_encode($raw, JSON_THROW_ON_ERROR));
        $files = (new PhpContractEmitter('Example\\BothRoles', 'example/both-roles'))->emit($modified);
        self::assertStringContainsString(
            'final class User extends \\SDKGenerator\\Runtime\\DTO',
            $files['src/DTOs/User.php'],
        );
        self::assertStringNotContainsString(
            'extends \\SDKGenerator\\Runtime\\Response',
            $files['src/DTOs/User.php'],
        );
        self::assertStringNotContainsString(
            'extends \\SDKGenerator\\Runtime\\Request',
            $files['src/DTOs/User.php'],
        );
    }

    public function testWirePropertyNamesAreMappedToSafePhpIdentifiers(): void
    {
        $raw = json_decode(
            (string) file_get_contents(__DIR__ . '/fixtures/accounts-openapi30.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $raw['components']['schemas']['User']['properties']['not-valid-name'] = ['type' => 'string'];
        $contract = (new SpecificationNormalizer())->fromJson(json_encode($raw, JSON_THROW_ON_ERROR));
        $files = (new PhpContractEmitter())->emit($contract);

        self::assertStringContainsString('public string $notValidName;', $files['src/DTOs/User.php']);
        self::assertStringContainsString("#[\\SDKGenerator\\Runtime\\Wire('not-valid-name')]\n    public string \$notValidName;", $files['src/DTOs/User.php']);
    }

    public function testReservedEnumCaseNamesAreMappedSafely(): void
    {
        $raw = json_decode(
            (string) file_get_contents(__DIR__ . '/fixtures/accounts-openapi30.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $raw['components']['schemas']['User']['properties']['role']['enum'][] = 'class';
        $contract = (new SpecificationNormalizer())->fromJson(json_encode($raw, JSON_THROW_ON_ERROR));
        $files = (new PhpContractEmitter())->emit($contract);

        self::assertStringContainsString("case Class_ = 'class';", $files['src/Enums/Role/UserEnum.php']);
    }

    public function testCollidingSanitizedEnumCaseNamesGetStableSuffixes(): void
    {
        $raw = json_decode(
            (string) file_get_contents(__DIR__ . '/fixtures/accounts-openapi30.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $raw['components']['schemas']['User']['properties']['role']['enum'][] = 'a';
        $raw['components']['schemas']['User']['properties']['role']['enum'][] = 'a+';
        $contract = (new SpecificationNormalizer())->fromJson(json_encode($raw, JSON_THROW_ON_ERROR));
        $files = (new PhpContractEmitter())->emit($contract);

        self::assertStringContainsString("case A = 'a';", $files['src/Enums/Role/UserEnum.php']);
        self::assertStringContainsString("case A2 = 'a+';", $files['src/Enums/Role/UserEnum.php']);
    }

    public function testTopLevelStringEnumsGenerateBackedEnums(): void
    {
        $raw = json_decode(
            (string) file_get_contents(__DIR__ . '/fixtures/accounts-openapi30.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $raw['components']['schemas']['UserStatus'] = [
            'type' => 'string',
            'enum' => ['active', 'new'],
        ];
        $contract = (new SpecificationNormalizer())->fromJson(json_encode($raw, JSON_THROW_ON_ERROR));
        $files = (new PhpContractEmitter())->emit($contract);

        self::assertStringContainsString("case New_ = 'new';", $files['src/Enums/UserStatusEnum.php']);
    }

    public function testScalarAliasModelsNeedNoWrapperClass(): void
    {
        $raw = json_decode(
            (string) file_get_contents(__DIR__ . '/fixtures/accounts-openapi30.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $raw['components']['schemas']['UserId'] = ['type' => 'integer'];
        $contract = (new SpecificationNormalizer())->fromJson(json_encode($raw, JSON_THROW_ON_ERROR));

        $files = (new PhpContractEmitter())->emit($contract);
        self::assertArrayNotHasKey('src/DTOs/UserId.php', $files);
    }
}
