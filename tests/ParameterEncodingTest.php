<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use Example\{Cookies, Deep, Delimited, Objects, QueryLists, Reserved, Styles};
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use SDKClient\Authentication\{ApiKey, Security};
use SDKGenerator\Generator\Compiler\Source;
use SDKGenerator\Generator\Tests\Support\FixtureClient;
use SDKRuntime\Connector;

final class ParameterEncodingTest extends TestCase
{
    private static function connect(string $fixture, string $namespace, ?Security $security = null): FixtureClient
    {
        $contract = (new Source())->read(__DIR__ . "/fixtures/$fixture.json", strict: true);
        FixtureClient::load($contract, "Example\\$namespace");
        $sdk = "Example\\$namespace\\{$namespace}SDK";
        $http = new FixtureClient(new Response(204));
        $sdk::connect(new Connector('https://api.example.test/v1', http_errors: true, transport: $http, security: $security));
        return $http;
    }

    public function testLabelAndExplodedMatrixEncodeItemsBeforeJoining(): void
    {
        $http = self::connect('path-styles-openapi31', 'Styles');
        $selector = new Styles\DTO\Selector();
        $selector->active = false;
        $selector->code = 'a/b';
        $selector->count = 0;
        Styles\Api\ItemsApi::getByCodeAndIdsAndSelector(
            new Styles\Path\CodeIdsSelectorPath([
                'code' => 'x/y', 'ids' => new Styles\Collections\Strings(['a,b', 'ñ']), 'selector' => $selector,
            ]),
            new Styles\Query\BodyIdsQuery(['body' => 'query body', 'ids' => new Styles\Collections\Integers([2, 3])]),
            new Styles\Headers\XTraceHeaders(['X-Trace' => 'trace']),
        );
        $request = $http->requests[0];
        self::assertSame('/v1/items/.x%2Fy/;ids=a%2Cb;ids=%C3%B1/.active=false.code=a%2Fb.count=0', $request->getUri()->getPath());
        self::assertSame('body=query%20body&ids=2&ids=3', $request->getUri()->getQuery());
        self::assertSame('trace', $request->getHeaderLine('X-Trace'));
    }

    public function testSwaggerSeparatorsAreEncodedInPathsAndLiteralInHeaders(): void
    {
        $http = self::connect('delimited-parameters-swagger2', 'Delimited');
        $path = new Delimited\Collections\Strings(['a/b', '%2F', 'ñ']);
        $header = new Delimited\Collections\Strings(['alpha', 'beta']);
        Delimited\Api\ItemsApi::getBySpacesAndTabsAndPipes(
            new Delimited\Path\PipesSpacesTabsPath(['spaces' => $path, 'tabs' => $path, 'pipes' => $path]),
            headers: new Delimited\Headers\XPipesXSpacesXTabsHeaders(['X-Spaces' => $header, 'X-Tabs' => $header, 'X-Pipes' => $header]),
        );
        $request = $http->requests[0];
        self::assertSame('/v1/items/a%2Fb%20%252F%20%C3%B1/a%2Fb%09%252F%09%C3%B1/a%2Fb%7C%252F%7C%C3%B1', $request->getUri()->getPath());
        self::assertSame('alpha beta', $request->getHeaderLine('X-Spaces'));
        self::assertSame("alpha\tbeta", $request->getHeaderLine('X-Tabs'));
        self::assertSame('alpha|beta', $request->getHeaderLine('X-Pipes'));
    }

    public function testCookiesKeepEmptyValuesAndMergeWithHeaderAndSecurity(): void
    {
        $http = self::connect('cookies-openapi31', 'Cookies', new Security(['Session' => ApiKey::cookie('session', 'token')]));
        Cookies\Api\ItemsApi::get(
            new Cookies\Cookies\CountEmptyModelEnabledThemeCookies(['theme' => 'a/b,ñ', 'enabled' => false, 'count' => 0, 'empty' => '']),
            headers: new Cookies\Headers\CookieHeaders(['cookie' => 'caller=ok']),
        );
        self::assertSame('caller=ok; count=0; empty=; enabled=false; theme=a%2Fb%2C%C3%B1; session=token', $http->requests[0]->getHeaderLine('Cookie'));
    }

    public function testOnlyDeclaredQueryValuesPreserveReservedCharacters(): void
    {
        $http = self::connect('reserved-query-openapi31', 'Reserved', new Security(['Key' => ApiKey::query('k', '%2F')]));
        $filter = new Reserved\DTO\BodyFilterKLabelsPlainQQueryFilter();
        $filter->code = 'x/y';
        Reserved\Api\ItemsApi::get(new Reserved\Query\BodyFilterKLabelsPlainQQuery([
            'q' => 'a/b%26c?x', 'body' => 'query/body', 'labels' => new Reserved\Collections\Strings(['a/b', 'c?d']),
            'filter' => $filter, 'plain' => 'a/b',
        ]));
        self::assertSame('body=query/body&filter%5Bcode%5D=x/y&labels=a/b&labels=c?d&plain=a%2Fb&q=a/b%26c?x&k=%252F', $http->requests[0]->getUri()->getQuery());
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Ambiguous reserved query value');
        Reserved\Api\ItemsApi::get(new Reserved\Query\BodyFilterKLabelsPlainQQuery(['q' => 'x&extra=1']));
    }

    public function testDeepObjectsUseWireNamesAndKeepMapKeys(): void
    {
        $http = self::connect('query-objects-openapi31', 'Deep');
        $filter = new Deep\DTO\BodyFilterOptionsQueryBody();
        $filter->active = false;
        $filter->cityName = 'ñ &+';
        $filter->secret = 'yes';
        $filter->state = Deep\Enums\State::Open;
        Deep\Api\ItemsApi::get(new Deep\Query\BodyFilterOptionsQuery([
            'filter' => $filter, 'options' => new Deep\Collections\StringMap(['sort' => 'a,b|c', 0 => 'zero']),
        ]));
        self::assertSame('filter%5Bactive%5D=false&filter%5Bcity-name%5D=%C3%B1%20%26%2B&filter%5Bsecret%5D=yes&filter%5Bstate%5D=open&options%5Bsort%5D=a%2Cb%7Cc&options%5B0%5D=zero', $http->requests[0]->getUri()->getQuery());
    }

    public function testObjectEncodingDependsOnLocationAndExplode(): void
    {
        $http = self::connect('object-parameters-openapi31', 'Objects');
        $selector = new Objects\DTO\Selector();
        $selector->active = false;
        $selector->code = 'safe';
        $selector->count = 0;
        Objects\Api\ItemsApi::getBySelector(
            new Objects\Path\SelectorPath(['selector' => $selector]),
            new Objects\Query\BodyFilterLabelsQuery(['filter' => $selector, 'labels' => new Objects\Collections\StringMap(['tag' => 'x y'])]),
            new Objects\Headers\XFilterHeaders(['X-Filter' => $selector]),
        );
        $request = $http->requests[0];
        self::assertSame('/v1/items/active,false,code,safe,count,0', $request->getUri()->getPath());
        self::assertSame('filter=active,false,code,safe,count,0&tag=x%20y', $request->getUri()->getQuery());
        self::assertSame('active=false,code=safe,count=0', $request->getHeaderLine('X-Filter'));
    }

    public function testDelimitedQueryEscapesValuesSeparatelyAndOmitsEmptyLists(): void
    {
        $http = self::connect('query-delimited-openapi31', 'QueryLists');
        QueryLists\Api\ItemsApi::get(new QueryLists\Query\ListItemsQuery([
            'codes' => new QueryLists\Collections\Strings(['a,b', 'c']),
            'ids' => new QueryLists\Collections\Integers([1, 2]),
            'flags' => new QueryLists\Collections\Booleans([true, false]),
            'weights' => new QueryLists\Collections\Numbers(),
        ]));
        self::assertSame('codes=a%2Cb%7Cc&flags=true%20false&ids=1%202', $http->requests[0]->getUri()->getQuery());
    }
}
