<?php
declare(strict_types=1);

use Example\Live\Api\{ApiV1ActivitiesApi, CurrenciesApi, PetFindByStatusApi, StatusApi};
use Example\Live\Collections\FindPetsByStatusQueryStatus;
use Example\Live\DTOs\{Activity, Pet};
use Example\Live\Enums\Pet\FindByStatus\Get\QueryStatus;
use Example\Live\LiveSDK;
use Example\Live\Path\IdPath;
use Example\Live\Query\FindPetsByStatusQuery;
use SDKClient\Authentication\{Bearer, Security};
use SDKRuntime\{ApiException, Connector};
use SDKRuntime\Request\Headers;
use TypedArray\{TypedCollection, TypedMap};

[, $api, $sdk] = $argv;
require $sdk . '/vendor/autoload.php';

$base = match ($api) {
    'petstore2' => 'https://petstore.swagger.io/v2',
    'petstore3' => 'https://petstore3.swagger.io/api/v3',
    'frankfurter' => 'https://api.frankfurter.dev/v1',
    'fakerestapi' => 'https://fakerestapi.azurewebsites.net',
    'httpbin' => 'https://httpbin.org',
};
LiveSDK::connect(new Connector(
    $base,
    http_errors: true,
    headers: new Headers(['Accept' => 'application/json']),
    security: str_starts_with($api, 'petstore') ? new Security(['petstore_auth' => new Bearer('demo-token')]) : null,
));

switch ($api) {
    case 'petstore2':
    case 'petstore3':
        $query = new FindPetsByStatusQuery();
        $query->status = $api === 'petstore2' ? new FindPetsByStatusQueryStatus([QueryStatus::Available]) : QueryStatus::Available;
        $pets = PetFindByStatusApi::get($query);
        if (!$pets instanceof TypedCollection || !count($pets) || !$pets[0] instanceof Pet) {
            throw new RuntimeException('Expected a typed collection of available pets.');
        }
        break;

    case 'frankfurter':
        $currencies = CurrenciesApi::get();
        if (!$currencies instanceof TypedMap || !isset($currencies['EUR'], $currencies['USD'])) {
            throw new RuntimeException('Expected currency codes as map keys.');
        }
        break;

    case 'fakerestapi':
        $activity = ApiV1ActivitiesApi::getById(new IdPath(['id' => 1]));
        $all = ApiV1ActivitiesApi::get();
        if (!$activity instanceof Activity || $activity->id !== 1 || !$all instanceof TypedCollection
            || !count($all) || !$all[0] instanceof Activity) {
            throw new RuntimeException('Expected an activity and a typed collection.');
        }
        break;

    case 'httpbin':
        StatusApi::getByCodes('200');
        try {
            StatusApi::getByCodes('404');
            throw new RuntimeException('Missing exception for HTTP 404.');
        } catch (ApiException $error) {
            if ($error->getCode() !== 404) {
                throw $error;
            }
        }
        break;
}

echo "$api read-only smoke passed.\n";
