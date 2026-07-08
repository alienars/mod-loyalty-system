<?php

namespace LoyaltySystem\Bootstrap;

/**
 * PSR-4 autoloader for LoyaltySystem\.
 *
 * Prefers vendor/autoload.php (composer) when present;
 * otherwise registers a lightweight fallback so the module works
 * on WHMCS hosts where composer install isn't possible.
 */
class Autoloader
{
    const PREFIX = 'LoyaltySystem\\';
    const PREFIX_LEN = 14;

    private static $registered = false;
    private static $baseDir;

    public static function register()
    {
        if (self::$registered) {
            return;
        }

        $vendorAutoload = __DIR__ . '/../../vendor/autoload.php';
        if (file_exists($vendorAutoload)) {
            require_once $vendorAutoload;
            self::$registered = true;
            return;
        }

        self::$baseDir = realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR;
        spl_autoload_register([__CLASS__, 'load']);
        self::$registered = true;
    }

    public static function load($class)
    {
        if (strncmp(self::PREFIX, $class, self::PREFIX_LEN) !== 0) {
            return false;
        }

        $relative = substr($class, self::PREFIX_LEN);
        $file = self::$baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

        if (is_file($file)) {
            require_once $file;
            return true;
        }
        return false;
    }
}
