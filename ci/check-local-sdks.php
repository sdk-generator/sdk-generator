<?php
declare(strict_types=1);

use SDKGenerator\Generator\Compiler;
use SDKGenerator\Generator\Compiler\Source;

require __DIR__ . '/../vendor/autoload.php';

// Run from a checkout alongside the SDKs. Never overwrite the candidate being reviewed.
$root = dirname(__DIR__, 2);
if ($argc !== 2) {
    fwrite(STDERR, "Usage: php ci/check-local-sdks.php <external-contracts>\n");
    exit(2);
}
$external = $argv[1];
$contracts = [
    'aplazame-sdk' => 'contract/aplazame.json',
    'casafari-sdk' => 'contract/openapi.json',
    'catastro-sdk' => 'contract/openapi.json',
    'commercetools-sdk' => 'api/api.raml',
    'deepl-sdk' => 'contract/deepl-openapi.yaml',
    'dog-ceo-sdk' => 'contract/dog-ceo.har',
    'elife-sdk' => 'contract/api.raml',
    'floorfy-sdk' => 'contract/floorfy.json',
    'frankfurter-sdk' => 'contract/frankfurter.json',
    'gocardless-sdk' => 'contract/gocardless.json',
    'infobip-sdk' => 'contract/infobip.json',
    'mailjet-sdk' => 'contract/mailjet.yaml',
    'marketo-sdk' => 'contract/marketo.json',
    'mollie-sdk' => 'mollie.json',
    'nager-date-sdk' => 'contract/nager-date.json',
    'neutrinoapi-sdk' => 'contract/neutrino.json',
    'restb-sdk' => 'contract/restb.json',
    'rick-and-morty-sdk' => 'rick.postman_collection.json',
    'sendbird-sdk' => 'contract/sendbird-openapi.yaml',
    'sendgrid-sdk' => 'contract/sendgrid.json',
    'spaceflight-news-sdk' => 'contract/spaceflight-news.json',
    'stripe-sdk' => 'contract/stripe-spec3.json',
    'themealdb-sdk' => 'contract/themealdb.har',
    'trustpilot-sdk' => 'contract/openapi.json',
    'uda-sdk' => 'contract/uda-pulse-api.json',
];

$failed = false;
foreach ($contracts as $sdk => $source) {
    $base = str_starts_with($source, 'contract/') ? $root : $external;
    $file = "$base/$sdk/$source";
    $project = "$root/$sdk";
    try {
        $manifest = json_decode(file_get_contents("$project/composer.json"), true, flags: JSON_THROW_ON_ERROR);
        $namespace = array_search('src/', $manifest['autoload']['psr-4'], true);
        $compiler = new Compiler(rtrim($namespace, '\\'), $manifest['name']);
        $contract = (new Source())->read(
            $file,
            validateFormats: $sdk === 'casafari-sdk',
            repair: true,
            skipUnsupported: $sdk === 'commercetools-sdk',
        );

        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$project/src", FilesystemIterator::SKIP_DOTS)) as $path) {
            $files[str_replace('\\', '/', substr($path->getPathname(), strlen($project) + 1))] = true;
        }
        $count = count($files);
        foreach ($compiler->files($contract) as $path => $expected) {
            if ($path === 'composer.json') {
                $required = json_decode($expected, true, flags: JSON_THROW_ON_ERROR)['require'];
                if (array_diff_assoc($required, $manifest['require'])) {
                    throw new RuntimeException('Check generated dependencies in composer.json');
                }
            }
            if (!str_starts_with($path, 'src/')) {
                continue;
            }
            if (!isset($files[$path]) || str_replace("\r\n", "\n", file_get_contents("$project/$path")) !== str_replace("\r\n", "\n", $expected)) {
                throw new RuntimeException("Missing or different file: $path");
            }
            unset($files[$path]);
        }
        if ($files) {
            throw new RuntimeException('Unexpected file: ' . array_key_first($files));
        }
        printf("%s: %d files match the contract.\n", $sdk, $count);
    } catch (Throwable $e) {
        fwrite(STDERR, "$sdk: {$e->getMessage()}\n");
        $failed = true;
    }
}
exit((int) $failed);
