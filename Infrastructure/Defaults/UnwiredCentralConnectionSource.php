<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Defaults;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\PlatformConsole\API\Exceptions\ConsoleRefused;
use Plugins\PlatformConsole\Application\Contracts\CentralConnectionSource;

/**
 * The refusing default for {@see CentralConnectionSource}. It throws, and it
 * never returns the request's port: that substitution is the defect the
 * contract exists to prevent.
 */
final class UnwiredCentralConnectionSource implements CentralConnectionSource
{
    public function database(): DatabasePort
    {
        throw ConsoleRefused::unavailable();
    }
}
