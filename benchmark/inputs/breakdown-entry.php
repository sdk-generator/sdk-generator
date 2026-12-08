<?php
declare(strict_types=1);

// Select a runtime implementation before any runtime class is loaded.
[, $runtimeSource, $mode, $scenario, $sdk, $calls] = $argv;
$loader = require $sdk . '/vendor/autoload.php';
$loader->addPsr4('SDKGenerator\\Runtime\\', $runtimeSource . '/', true);
$classes = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($runtimeSource, FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php') {
        $relative = substr($file->getPathname(), strlen($runtimeSource) + 1, -4);
        $classes['SDKGenerator\\Runtime\\' . str_replace('/', '\\', $relative)] = $file->getPathname();
    }
}
$loader->addClassMap($classes);
if (!str_starts_with((new ReflectionClass(\SDKGenerator\Runtime\ApiClient::class))->getFileName(), realpath($runtimeSource) . '/')) {
    throw new RuntimeException('The selected runtime override was not loaded.');
}
$argv = [__FILE__, $mode, $scenario, $sdk, $calls];
require __DIR__ . '/bench-write.php';
