<?php
declare(strict_types=1);

// Create instrumented copies only. The read-only /bench packages are never modified.
[, $directory] = $argv;
if (file_exists($directory) || !mkdir($directory, 0755, true)) {
    throw new RuntimeException('Use a new directory for the profile harness.');
}

function insertOnce(string $code, string $before, string $after): string
{
    $result = str_replace($before, $after, $code, $count);
    if ($count !== 1) {
        throw new RuntimeException("Expected one profiling anchor: $before");
    }
    return $result;
}

foreach (['A', 'B', 'C'] as $variant) {
    $source = file_get_contents("/bench/sdk/$variant/vendor/sdk-generator/sdk-runtime/src/ApiClient.php");
    $source = insertOnce(
        $source,
        '??= Operation::fromArray($spec);',
        '??= \StripeProfile::time("operation metadata", static fn () => Operation::fromArray($spec));'
    );
    $source = insertOnce(
        $source,
        'InputBuilder::build($spec, $path, $parameters, $body, $body !== null)',
        '\StripeProfile::time("input", static fn () => InputBuilder::build($spec, $path, $parameters, $body, $body !== null))'
    );
    if ($variant !== 'A') {
        $source = insertOnce(
            $source,
            'InputBuilder::separate($path, $body, $query, $headers, $cookies)',
            '\StripeProfile::time("input", static fn () => InputBuilder::separate($path, $body, $query, $headers, $cookies))'
        );
    }
    $source = insertOnce(
        $source,
        'RequestBuilder::build($spec, $input)',
        '\StripeProfile::time("request preparation", static fn () => RequestBuilder::build($spec, $input))'
    );
    $source = insertOnce(
        $source,
        '$security = $spec->security === [] ? new AppliedSecurity() : SecurityApplier::apply($this->securityCredentials, $spec->security, static::SECURITY_SCHEMES);',
        '$security = \StripeProfile::time("security", fn () => $spec->security === [] ? new AppliedSecurity() : SecurityApplier::apply($this->securityCredentials, $spec->security, static::SECURITY_SCHEMES));'
    );
    $source = insertOnce(
        $source,
        '$url = $this->requestUrl($spec, $request, $security->query, $baseUrl);',
        '$url = \StripeProfile::time("request URL", function () use ($spec, $request, $security, &$baseUrl) { return $this->requestUrl($spec, $request, $security->query, $baseUrl); });'
    );
    $source = insertOnce(
        $source,
        '$this->exchange($spec, $url, $request, $security)',
        '\StripeProfile::time("PSR-7 and transport", fn () => $this->exchange($spec, $url, $request, $security))'
    );
    $source = insertOnce(
        $source,
        'return self::outcome($spec, $response);',
        'return \StripeProfile::time("response classification", static fn () => self::outcome($spec, $response));'
    );
    $source = insertOnce(
        $source,
        'ResponseDecoder::decode($spec, $outcome)',
        '\StripeProfile::time("response decoding and hydration", static fn () => ResponseDecoder::decode($spec, $outcome))'
    );
    file_put_contents("$directory/$variant.php", $source);
}

$worker = file_get_contents(__DIR__ . '/call.php');
$worker = insertOnce($worker, 'require $autoload;', <<<'PHP'
$loader = require $autoload;
require __DIR__ . '/profile-support.php';
$variant = basename(dirname($autoload, 2));
$loader->addClassMap([SDKGenerator\Runtime\ApiClient::class => __DIR__ . "/$variant.php"]);
$loader->unregister();
spl_autoload_register(static function (string $class) use ($loader): void {
    StripeProfile::autoload($loader, $class);
}, true, true);
PHP);
$worker = insertOnce(
    $worker,
    '$firstStart = hrtime(true);',
    'StripeProfile::start();' . PHP_EOL . '$firstStart = hrtime(true);'
);
$worker = insertOnce($worker, '$firstEnd = hrtime(true);', <<<'PHP'
$firstEnd = hrtime(true);
$firstProfile = StripeProfile::stop();
PHP);
$worker = insertOnce($worker, "'entry_ns' => " . '$entry,', <<<'PHP'
'entry_ns' => $entry,
    'first_profile' => $firstProfile,
PHP);
file_put_contents("$directory/call.php", $worker);
foreach (['profile-support.php', 'measure.php'] as $file) {
    copy(__DIR__ . "/$file", "$directory/$file");
}
