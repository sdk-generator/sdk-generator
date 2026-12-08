<?php
declare(strict_types=1);

const VARIANTS = ['A', 'B', 'C'];
const WARM_CALLS = 100;
const CACHE_FLAGS = [
    'opcache.enable=1',
    'opcache.enable_cli=1',
    'opcache.file_cache_only=1',
    'opcache.file_update_protection=0',
    'opcache.validate_timestamps=0',
    'opcache.jit=disable',
];

[, $out, $seedArgument, $runsArgument] = $argv + [null, null, '20261208', '60'];
$runs = (int) $runsArgument;
$seed = (int) $seedArgument;
if ($out === null || $runs < 31 || file_exists($out) || !mkdir($out, 0755, true)) {
    throw new InvalidArgumentException('Usage: php measure.php NEW_OUTPUT_DIR [SEED] [RUNS >= 31]');
}
if (!mkdir("$out/cache")) {
    throw new RuntimeException('Cannot create external cache directory.');
}

/** Linux hrtime uses the same monotonic clock in the parent and fresh CLI child. */
function sample(string $variant, array $flags, bool $verify): array
{
    $command = [PHP_BINARY, '-d', 'memory_limit=128M'];
    foreach ($flags as $flag) {
        array_push($command, '-d', $flag);
    }
    array_push(
        $command,
        __DIR__ . '/call.php',
        "/bench/sdk/$variant/vendor/autoload.php",
        $verify ? 'verify' : 'measure',
        (string) WARM_CALLS
    );

    $before = hrtime(true);
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    if ($process === false) {
        throw new RuntimeException("Cannot launch $variant PHP process.");
    }
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exit = proc_close($process);
    $elapsed = hrtime(true) - $before;
    if ($exit !== 0) {
        throw new RuntimeException("$variant PHP process failed ($exit): $stdout");
    }
    $result = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
    $result['process_entry_ns'] = $result['entry_ns'] - $before;
    if ($result['process_entry_ns'] <= 0 || $result['process_entry_ns'] >= $elapsed) {
        throw new RuntimeException('The process clocks did not agree.');
    }
    $result['process_to_first_ns'] = $result['first_end_ns'] - $before;
    unset($result['entry_ns'], $result['first_end_ns']);
    $result['whole_process_ns'] = $elapsed;
    return $result;
}

function writeJson(string $path, array $data): void
{
    if (file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL) === false) {
        throw new RuntimeException("Cannot write $path.");
    }
}

$plain = ['opcache.enable_cli=0', 'opcache.jit=disable'];
$flags = [];
$checks = [];
foreach (VARIANTS as $variant) {
    $cache = "$out/cache/$variant";
    mkdir($cache);
    $flags[$variant] = [
        'plain' => $plain,
        'file-cache' => [...CACHE_FLAGS, "opcache.file_cache=$cache"],
    ];
    $checks[$variant] = sample($variant, $plain, true);
    if ($checks[$variant]['request'] !== $checks['A']['request']
        || $checks[$variant]['hydrated'] !== $checks['A']['hydrated']) {
        throw new RuntimeException("Non-equivalent Stripe behavior in variant $variant.");
    }
    sample($variant, $flags[$variant]['file-cache'], false);
    $cached = sample($variant, $flags[$variant]['file-cache'], true);
    $missing = array_filter($cached['files'], static fn (string $file): bool => glob("$cache/*$file.bin") === []);
    if ($missing !== [] || $cached['files'] !== $checks[$variant]['files']) {
        throw new RuntimeException("Incomplete cache verification for $variant: " . json_encode($missing));
    }
    $checks[$variant]['cached_php_files'] = count($cached['files']);
    $checks[$variant]['cache_missing_paths'] = array_values($missing);
}
writeJson("$out/preflight.json", $checks);

// Balance variant positions and mode ordering in each 12-block group.
mt_srand($seed);
$orders = [
    ['A', 'B', 'C'], ['A', 'C', 'B'], ['B', 'A', 'C'],
    ['B', 'C', 'A'], ['C', 'A', 'B'], ['C', 'B', 'A'],
];
$design = [];
foreach ($orders as $order) {
    $design[] = [$order, ['plain', 'file-cache']];
    $design[] = [$order, ['file-cache', 'plain']];
}
$schedule = [];
while (count($schedule) < $runs) {
    shuffle($design);
    array_push($schedule, ...$design);
}
$raw = fopen("$out/raw.jsonl", 'xb');
if ($raw === false) {
    throw new RuntimeException('Cannot open raw samples file.');
}
for ($block = 0; $block < $runs; $block++) {
    [$order, $modes] = $schedule[$block];
    $position = 0;
    foreach ($modes as $mode) {
        foreach ($order as $variant) {
            $row = sample($variant, $flags[$variant][$mode], false);
            $row = ['block' => $block + 1, 'position' => ++$position, 'mode' => $mode, 'variant' => $variant] + $row;
            if (fwrite($raw, json_encode($row, JSON_THROW_ON_ERROR) . PHP_EOL) === false) {
                throw new RuntimeException('Cannot append raw sample.');
            }
        }
    }
}
fclose($raw);
writeJson("$out/run.json", [
    'php' => PHP_VERSION,
    'zend' => zend_version(),
    'os' => php_uname(),
    'extensions' => get_loaded_extensions(),
    'cpus_allowed' => trim(implode('', preg_grep('/^Cpus_allowed_list:/', file('/proc/self/status')))),
    'seed' => $seed,
    'blocks' => $runs,
    'warm_calls_per_process' => WARM_CALLS,
    'php_flags' => $flags,
]);
printf("Retained %d samples in %s\n", $runs * 6, $out);
