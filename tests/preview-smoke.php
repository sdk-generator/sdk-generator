<?php
declare(strict_types=1);

use Composer\InstalledVersions;
use Example\Catalog\DTOs\{Book, Warehouse};
use TypedArray\TypedCollection;

[, $sdk, $name] = $argv;
require $sdk . '/vendor/autoload.php';

if (InstalledVersions::isInstalled('sdk-generator/sdk-generator')) {
    throw new RuntimeException('The generated package must work independently of the generator.');
}
foreach (['sdk-runtime' => 4, 'typed-array' => 2, 'sdk-client' => 0] as $package => $major) {
    $version = InstalledVersions::getVersion("sdk-generator/$package");
    if (!str_starts_with((string) $version, "$major.")) {
        throw new RuntimeException("Unexpected $package version $version.");
    }
}

// Loading the classes catches missing parents and incompatible declarations even in uncalled operations.
$operations = 0;
$files = new RecursiveDirectoryIterator($sdk . '/src/Api', FilesystemIterator::SKIP_DOTS);
foreach (new RecursiveIteratorIterator($files) as $path) {
    $file = substr($path->getPathname(), strlen($sdk . '/src/'), -4);
    $class = new ReflectionClass('Example\\' . $name . '\\' . str_replace('/', '\\', $file));
    foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->isStatic() && $method->getDeclaringClass()->name === $class->name) {
            ++$operations;
        }
    }
}
$expected = match ($name) {
    'Accounts', 'Catalog' => 2,
    'Casafari' => 46,
};
if ($operations !== $expected) {
    throw new RuntimeException("$name exposes $operations operations, expected $expected.");
}

if ($name === 'Accounts') {
    require __DIR__ . '/../ci/accounts.php';
} elseif ($name === 'Catalog') {
    $payload = (object) [
        'sku' => 'T1', 'title' => 'Example', 'price' => 8.5, 'genre' => 'fiction',
        'warehouse' => (object) ['region' => 'north'], 'tags' => ['a', 'b'],
    ];
    $book = Book::hydrate($payload);
    if (!$book->warehouse instanceof Warehouse || !$book->tags instanceof TypedCollection
        || $book->genre->value !== 'fiction' || $book->payload() != $payload) {
        throw new RuntimeException('The catalog did not round-trip.');
    }
}
echo "$name installed independently and loaded $operations operations.\n";
