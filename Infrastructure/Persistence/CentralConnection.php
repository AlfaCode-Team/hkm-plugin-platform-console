<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;

/**
 * ONE handle to the central database, shared by every repository and by the
 * transaction manager.
 *
 * Bound with `singleton()`, never `bind()`: a non-shared binding re-runs the
 * factory on every `make()`, and under a TRANSIENT `DatabasePort` each run opens
 * a new PDO, so a transaction would bracket a connection the writes never use.
 */
final readonly class CentralConnection
{
    public function __construct(
        public DatabasePort $db,
    ) {}
}
