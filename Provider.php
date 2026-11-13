<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole;

use AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Contracts\ModuleContract;
use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Events\EventBus;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Cli\CliPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Http\HttpPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Worker\WorkerPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HashingPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\SystemClock;
use Plugins\PlatformConsole\API\Contracts\PlatformConsoleContract;
use Plugins\PlatformConsole\Application\Contracts\CentralConnectionSource;
use Plugins\PlatformConsole\Application\Services\ConsoleService;
use Plugins\PlatformConsole\Infrastructure\Defaults\UnwiredCentralConnectionSource;
use Plugins\PlatformConsole\Infrastructure\Persistence\AuditRepository;
use Plugins\PlatformConsole\Infrastructure\Persistence\BroadcastRepository;
use Plugins\PlatformConsole\Infrastructure\Persistence\CentralConnection;
use Plugins\PlatformConsole\Infrastructure\Persistence\OperatorRepository;
use Plugins\PlatformConsole\Infrastructure\Persistence\TaskRepository;

/**
 * PlatformConsole — wires the `platform.console` domain.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * EVERY REPOSITORY HOLDS THE CENTRAL CONNECTION
 * ════════════════════════════════════════════════════════════════════════════
 * The kernel's `DatabasePort` in a request container is, under Tenancy, the
 * connection of the TENANT that request belongs to. A console write taken from it
 * would land in a school's database. So nothing here resolves `DatabasePort`. The
 * repositories are built over {@see CentralConnectionSource}, which the project
 * binds to the central database. Unbound, it refuses (503); it never falls back.
 *
 * The TransactionManager is bound explicitly over the same handle. The kernel's
 * default (`OnDemandLoader`) builds it from the CORE container's port, which is
 * the right database here only by accident of which port the project happened
 * to register there. A central module should not depend on that accident.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * SINGLETONS, AND WHY
 * ════════════════════════════════════════════════════════════════════════════
 * Shared, never `bind()`, for the connection holder, the manager and the
 * contract. The holder is INTERNAL (see below); the other two are public. A non-shared binding re-runs its factory on each `make()`; under a
 * transient port that is a new PDO each time, and a second TransactionManager has
 * its own depth counter, so a nested `begin()` would open a second real transaction.
 */
final class Provider implements ModuleContract
{
    public function solves(): string
    {
        return 'platform.console';
    }

    /** @return list<string> module DOMAINS, mirrors module.json "requires" */
    public function requires(): array
    {
        return ['database.management'];
    }

    /** @return list<class-string> */
    public function exposes(): array
    {
        return [PlatformConsoleContract::class];
    }

    public function register(ModuleContainer $container): void
    {
        // INTERNAL, not singleton(): this holder carries the raw central handle, and
        // a public binding would let any module that requires platform.console resolve
        // it and read the central tables. bindInternal() is shared for the request
        // too, so the one-handle guarantee holds (ContractWiringTest pins both).
        $container->bindInternal(
            CentralConnection::class,
            static fn ($c): CentralConnection => new CentralConnection($c->make(CentralConnectionSource::class)->database()),
        );

        $container->singleton(
            TransactionManager::class,
            static fn ($c): TransactionManager => new TransactionManager($c->make(CentralConnection::class)->db),
        );

        $container->bindInternal(
            OperatorRepository::class,
            static fn ($c): OperatorRepository => new OperatorRepository($c->make(CentralConnection::class)->db),
        );

        $container->bindInternal(
            TaskRepository::class,
            static fn ($c): TaskRepository => new TaskRepository($c->make(CentralConnection::class)->db),
        );

        $container->bindInternal(
            AuditRepository::class,
            static fn ($c): AuditRepository => new AuditRepository($c->make(CentralConnection::class)->db),
        );

        $container->bindInternal(
            BroadcastRepository::class,
            static fn ($c): BroadcastRepository => new BroadcastRepository($c->make(CentralConnection::class)->db),
        );

        // NO DEFAULT THAT ANSWERS. Guarded with has(): a project that binds the
        // central source keeps it; an unconditional bind() would replace it with
        // the refusing default, and the symptom would be a 503 with no cause.
        if (! $container->has(CentralConnectionSource::class)) {
            $container->bind(
                CentralConnectionSource::class,
                static fn (): CentralConnectionSource => new UnwiredCentralConnectionSource(),
            );
        }

        // The password hash port is the kernel's. No default: a console that cannot
        // verify a credential must not start. The boot fails here, not at login.
        $container->singleton(
            PlatformConsoleContract::class,
            static fn ($c): PlatformConsoleContract => new ConsoleService(
                operators:  $c->make(OperatorRepository::class),
                tasks:      $c->make(TaskRepository::class),
                audit:      $c->make(AuditRepository::class),
                broadcasts: $c->make(BroadcastRepository::class),
                transaction: $c->make(TransactionManager::class),
                hasher:     $c->make(HashingPort::class),
                clock:      $c->has(ClockPort::class) ? $c->make(ClockPort::class) : new SystemClock(),
                db:         $c->make(CentralConnection::class)->db,
            ),
        );
    }

    public function boot(HttpPipeline $http, CliPipeline $cli, WorkerPipeline $worker, EventBus $events): void
    {
        // Nothing. No event is published or subscribed; no job is declared.
        // The login route is NOT declared here either: a route in this module
        // would sit behind the same filters as the console, and the project owns
        // the sign-in page and its rate limit (see docs/PORT.md).
    }
}
