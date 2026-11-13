<?php

declare(strict_types=1);

/**
 * Test bootstrap.
 *
 * The KERNEL autoloader supplies `AlfacodeTeam\Ground` (MigratedSqlite,
 * FrozenClock) and the kernel's own classes. It is absent in a checkout with
 * no kernel beside it; the unit suite still runs, which is why the two are kept
 * apart.
 */
$kernel = '/Users/user/Documents/HKMCODE/PHP/vendor/autoload.php';

if (is_file($kernel)) {
    require $kernel;
}

spl_autoload_register(static function (string $class): void {
    foreach ([
        'Plugins\\PlatformConsole\\Tests\\' => __DIR__ . '/',
        'Plugins\\PlatformConsole\\'        => dirname(__DIR__) . '/',
    ] as $prefix => $base) {
        if (! str_starts_with($class, $prefix)) {
            continue;
        }
        $file = $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;

            return;
        }
    }
});
