#!/usr/bin/env php
<?php
declare(strict_types=1);

use SDKGenerator\Generator\Compiler;
use SDKGenerator\Generator\Compiler\Source;
use SDKGenerator\Generator\Diagnostics\DocumentInspector;
use SDKGenerator\Generator\Generation\PhpApiNameResolver;

require $_composer_autoload_path ?? __DIR__ . '/../vendor/autoload.php';

$usage = <<<'HELP'
Usage: generate-sdk.php [options] <contract> <new-directory> [Php\Namespace] <vendor/package>
       generate-sdk.php --inspect|--dry-run [options] <contract>
  --strict                     Refuse unsupported features or repairs
  --repair                     Apply and report known repairs (default outside strict mode)
  --skip-unsupported           Report and omit unsupported operations
  --validate-formats           Enforce supported schema formats
  --server=URL                 Origin for a document with no host
  --resolve-local-references   Enable local multi-file OpenAPI or Swagger
  --reference-root=DIR         Bound the local reference graph
  --postman-environment=FILE   Supply variables to Postman or HAR

HELP;

$arguments = $options = [];
foreach (array_slice($argv ?? [], 1) as $argument) {
    if ($argument === '--help') {
        echo $usage;
        exit(0);
    }
    if (!str_starts_with($argument, '--')) {
        $arguments[] = $argument;
    } elseif (preg_match('/^--(inspect|dry-run|strict|repair|skip-unsupported|validate-formats|resolve-local-references|separate-inputs)$/D', $argument, $parts)) {
        $options[$parts[1]] = true;
    } elseif (preg_match('/^--(reference-root|server|postman-environment)=(.+)$/D', $argument, $parts)) {
        $options[$parts[1]] = $parts[2];
    } else {
        fwrite(STDERR, match ($argument) {
            '--union-schemas' => '--union-schemas was removed. Union constraints now follow the contract automatically.',
            '--legacy-inputs' => '--legacy-inputs was removed in 4.0.0. Body, query, header and cookie arguments are separate.',
            default => "Unknown or incomplete option: $argument",
        } . "\n");
        exit(2);
    }
}
$inspect = isset($options['inspect']) || isset($options['dry-run']);
$strict = isset($options['strict']);
$resolveLocal = isset($options['resolve-local-references']);
$referenceRoot = $options['reference-root'] ?? null;
$server = $options['server'] ?? null;
$validateFormats = isset($options['validate-formats']);
if (($referenceRoot !== null && !$resolveLocal) || ($strict && (isset($options['repair']) || isset($options['skip-unsupported'])))
    || ($resolveLocal && isset($options['postman-environment']))
    || ($inspect ? count($arguments) !== 1 : !in_array(count($arguments), [3, 4], true))) {
    fwrite(STDERR, $usage);
    exit(2);
}

try {
    $input = $arguments[0];
    $environment = null;
    if (isset($options['postman-environment'])) {
        $file = $options['postman-environment'];
        if (!stream_is_local($file) || !is_file($file) || !is_readable($file)) {
            throw new InvalidArgumentException('Expected a readable local Postman environment.');
        }
        $environment = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($environment)) {
            throw new InvalidArgumentException('Invalid Postman environment.');
        }
    }
    if ($inspect) {
        if (!stream_is_local($input) || !is_file($input) || !is_readable($input)) {
            throw new InvalidArgumentException("Expected a readable local contract: $input.");
        }
        $inspector = new DocumentInspector();
        $report = $resolveLocal
            ? $inspector->inspectFile($input, $referenceRoot, $server, $validateFormats)
            : $inspector->inspect((string) file_get_contents($input), null, $input, $input, $environment, $server, $validateFormats);
        echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
        exit($report['strictlyAccepted'] ? 0 : 1);
    }

    $source = new Source();
    $contract = $source->read(
        $input, $strict, $validateFormats, $resolveLocal, $referenceRoot, $server,
        $environment, repair: !$strict, skipUnsupported: isset($options['skip-unsupported']),
    );
    foreach ($source->notes as $note) {
        fwrite(STDERR, "$note\n");
    }
    $output = $arguments[1];
    $namespace = count($arguments) === 4 ? $arguments[2] : PhpApiNameResolver::fromTitle($contract->title);
    $compiler = new Compiler($namespace, $arguments[count($arguments) - 1]);
    $count = $compiler->write($contract, $output);
    fwrite(STDOUT, "Generated $count files in $output\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'Generation failed: ' . $error->getMessage() . "\n");
    exit(1);
}
