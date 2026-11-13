<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Application\Contracts;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;

/**
 * The CENTRAL database, and only the central database.
 *
 * This is the one port the console's repositories are built over. It is NOT
 * the request's `DatabasePort`: under Tenancy that port is rebound to the
 * tenant's own database for every school request, so a console write taken from
 * it lands in a school's database and the operator seats are never found. The
 * project binds this interface to `$manager->default()` (the central connection).
 *
 * There is no default that answers: {@see \Plugins\PlatformConsole\Infrastructure\Defaults\UnwiredCentralConnectionSource}
 * refuses, so an unbound console is unavailable, never quietly a tenant's.
 */
interface CentralConnectionSource
{
    public function database(): DatabasePort;
}
