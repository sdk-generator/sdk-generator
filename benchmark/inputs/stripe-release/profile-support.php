<?php
declare(strict_types=1);

final class StripeProfile
{
    private static bool $active = false;
    private static int $depth = 0;
    private static int $autoloadNs = 0;
    private static array $classes = [];
    private static array $phases = [];

    public static function start(): void
    {
        self::$active = true;
    }

    public static function stop(): array
    {
        self::$active = false;
        return [
            'autoload_ns' => self::$autoloadNs,
            'outer_autoloads_ns' => self::$classes,
            'phases' => self::$phases,
        ];
    }

    public static function autoload(Composer\Autoload\ClassLoader $loader, string $class): void
    {
        if (!self::$active || self::$depth > 0) {
            $loader->loadClass($class);
            return;
        }
        self::$depth++;
        $start = hrtime(true);
        try {
            $loader->loadClass($class);
        } finally {
            $ns = hrtime(true) - $start;
            self::$depth--;
            self::$autoloadNs += $ns;
            self::$classes[$class] = $ns;
        }
    }

    public static function time(string $phase, Closure $run): mixed
    {
        if (!self::$active) {
            return $run();
        }
        $autoloadBefore = self::$autoloadNs;
        $start = hrtime(true);
        try {
            return $run();
        } finally {
            $ns = hrtime(true) - $start;
            self::$phases[$phase] = [
                'inclusive_ns' => $ns,
                'autoload_ns' => self::$autoloadNs - $autoloadBefore,
            ];
        }
    }
}
