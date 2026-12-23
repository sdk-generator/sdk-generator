<?php
declare(strict_types=1);

/** Verify the Packagist release, including the Composer binary, outside this checkout. */
function runPublished(array $command): int
{
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start ' . $command[0]);
    }
    return proc_close($process);
}

[, $tag, $commit] = $argv;
if (!preg_match('/^v\d+\.\d+\.\d+$/D', $tag)) {
    throw new RuntimeException('Expected a stable tag.');
}
$directory = sys_get_temp_dir() . '/published-generator-' . bin2hex(random_bytes(8));
mkdir($directory, 0700, true);
file_put_contents($directory . '/composer.json', json_encode([
    'name' => 'example/installed-generator',
    'require' => ['sdk-generator/sdk-generator' => substr($tag, 1)],
], JSON_THROW_ON_ERROR));

// Packagist indexes Git tags asynchronously. Do not mask a stale package with a VCS repository.
for ($attempt = 1; ; ++$attempt) {
    if (runPublished(['composer', 'install', "--working-dir=$directory", '--no-interaction', '--no-cache', '--prefer-dist', '--no-progress']) === 0) {
        break;
    }
    if ($attempt === 10) {
        throw new RuntimeException("Packagist could not install $tag.");
    }
    sleep(15);
}
require $directory . '/vendor/autoload.php';
if (Composer\InstalledVersions::getReference('sdk-generator/sdk-generator') !== $commit) {
    throw new RuntimeException("Installed $tag does not match the release commit.");
}

$root = dirname(__DIR__);
$sdk = $directory . '/accounts';
if (runPublished([
    PHP_BINARY, $directory . '/vendor/bin/generate-sdk.php', '--strict', '--resolve-local-references',
    $root . '/tests/fixtures/multifile-accounts/api.json', $sdk, 'Example\Accounts', 'example/accounts',
]) !== 0 || runPublished(['bash', $root . '/ci/install-generated.sh', $sdk, 'Accounts']) !== 0) {
    throw new RuntimeException("Installed $tag did not produce a working package.");
}
