<?php
declare(strict_types=1);

use Example\Accounts\AccountsSDK;
use Example\Accounts\Api\UsersApi;
use Example\Accounts\DTOs\{NewUser, User};
use Example\Accounts\Query\Users\ById\Get as GetUserQuery;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\{RequestInterface, ResponseInterface};
use SDKClient\Transport\Transport;
use SDKRuntime\Connector;
use SDKRuntime\Models\ValidationException;
use TypedArray\TypedCollection;

require $argv[1] . '/vendor/autoload.php';

$http = new class implements Transport {
    public int $calls = 0;

    public function send(RequestInterface $request, bool $stream = false): ResponseInterface
    {
        ++$this->calls;
        $uri = $request->getUri();
        $method = $request->getMethod();
        $expected = match ($method) {
            'GET' => '/v1/users/7?verbose=false',
            'POST' => '/v1/users',
        };
        if ($request->getRequestTarget() !== $expected || ($method === 'POST'
            && json_decode((string) $request->getBody(), true) !== ['name' => 'Ana'])) {
            throw new RuntimeException("Unexpected request $method $uri");
        }
        $user = [
            'id' => 7, 'name' => $method === 'GET' ? $uri->getHost() : 'Ana',
            'role' => 'admin', 'nickname' => null, 'profile' => ['visits' => 2], 'labels' => ['a', 'b'],
        ];
        return new Response($method === 'POST' ? 201 : 200, ['Content-Type' => 'application/json'], json_encode($user, JSON_THROW_ON_ERROR));
    }
};

AccountsSDK::connect(new Connector('https://primary.test/v1', http_errors: true, transport: $http));
$secondary = new Connector('https://secondary.test/v1', http_errors: true, transport: $http);
$query = new GetUserQuery();
$query->verbose = false;
$user = UsersApi::getById(7, $query);
if (!$user instanceof User || $user->name !== 'primary.test' || $user->role->value !== 'admin'
    || $user->profile->visits !== 2 || $user->nickname !== null
    || !$user->labels instanceof TypedCollection || $user->labels[1] !== 'b'
    || UsersApi::getById(7, $query, connector: $secondary)->name !== 'secondary.test') {
    throw new RuntimeException('Unexpected user or crossed connections.');
}
$body = new NewUser();
try {
    UsersApi::post($body);
    throw new RuntimeException('Missing required name was accepted.');
} catch (ValidationException) {
}
$body->name = 'Ana';
if (UsersApi::post($body)->name !== 'Ana' || UsersApi::getById(7, $query)->name !== 'primary.test' || $http->calls !== 4) {
    throw new RuntimeException('Failed to validate, POST or reuse the default connection.');
}
echo "Accounts GET, POST, validation, nested data and connector override OK\n";
