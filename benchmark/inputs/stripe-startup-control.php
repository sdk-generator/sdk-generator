<?php
declare(strict_types=1);
[, $runtimeSource, $sdk, $tool] = $argv;
$loader = require $sdk . '/vendor/autoload.php';
if (array_filter(array_keys($loader->getClassMap()), static fn (string $class): bool => str_starts_with($class, 'SDKGenerator\\Runtime\\')) !== []) {
    throw new RuntimeException('This control needs a PSR-4 runtime without a pre-existing runtime class map.');
}
$loader->setPsr4('SDKGenerator\\Runtime\\', $runtimeSource . '/');
$entry = dirname(__DIR__, 2) . '/benchmark/competitors/stripe-call.php';
$argv = [$entry, $tool, $sdk . '/vendor/autoload.php'];
require $entry;
