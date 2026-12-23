<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use FilesystemIterator;
use InvalidArgumentException;
use ParseError;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/** Stage files beside the destination so a failed generation cannot leave a partial SDK. */
final class PackageWriter
{
    /** @param iterable<string,string> $files */
    public static function write(string $directory, iterable $files, string $base): int
    {
        $directory = rtrim($directory, "/\\");
        if ($directory === '' || str_contains($directory, "\0") || str_contains($directory, '://')
            || in_array(basename($directory), ['.', '..'], true)) {
            throw new InvalidArgumentException('Choose a local directory for the new SDK.');
        }
        self::assertAbsent($directory);
        $parent = dirname($directory);
        if (!is_dir($parent) && !mkdir($parent, 0777, true)) {
            throw new RuntimeException("Cannot create parent directory: $parent.");
        }
        $stage = $parent . '/.sdk-' . bin2hex(random_bytes(12));
        if (!mkdir($stage, 0700)) {
            throw new RuntimeException("Cannot create staging directory in $parent.");
        }
        try {
            $seen = [];
            foreach ($files as $path => $source) {
                $key = strtolower($path);
                if (isset($seen[$key]) || !preg_match('~^(?:composer\.json|README\.md|src/(?:[A-Za-z_]\w*/)*[A-Za-z_]\w*\.php)$~D', $path)) {
                    throw new InvalidArgumentException("Invalid or duplicate SDK file: $path.");
                }
                $seen[$key] = true;
                if (str_ends_with($path, '.php')) {
                    try {
                        PhpToken::tokenize($source, TOKEN_PARSE);
                    } catch (ParseError $error) {
                        throw new RuntimeException("$path: " . $error->getMessage(), previous: $error);
                    }
                }
                $file = "$stage/$path";
                $folder = dirname($file);
                if (!is_dir($folder) && !mkdir($folder, 0777, true)) {
                    throw new RuntimeException("Cannot create folder for $path.");
                }
                if (file_put_contents($file, $source) !== strlen($source)) {
                    throw new RuntimeException("Cannot write $path.");
                }
            }
            if (!isset($seen['composer.json'], $seen[strtolower($base)])) {
                throw new InvalidArgumentException('The package must contain a Composer manifest and a client.');
            }
            self::assertAbsent($directory);
            if (!rename($stage, $directory)) {
                throw new RuntimeException("Cannot install generated SDK at $directory.");
            }
            return count($seen);
        } finally {
            if (is_dir($stage)) {
                $tree = new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS);
                /** @var \SplFileInfo $entry */
                foreach (new RecursiveIteratorIterator($tree, RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                    $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
                }
                rmdir($stage);
            }
        }
    }

    private static function assertAbsent(string $directory): void
    {
        clearstatcache(true, $directory);
        if (file_exists($directory) || is_link($directory)) {
            throw new InvalidArgumentException("Destination already exists: $directory.");
        }
    }
}
