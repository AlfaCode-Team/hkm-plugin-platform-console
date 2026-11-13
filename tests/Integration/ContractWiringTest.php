<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Integration;

use AlfacodeTeam\Ground\Fakes\MigratedSqlite;
use AlfacodeTeam\PhpServicePlatform\Kernel\Container\CoreContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\ScopeViolationException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HashingPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\API\Contracts\PlatformConsoleContract;
use Plugins\PlatformConsole\API\DTO\CreateTaskCommand;
use Plugins\PlatformConsole\API\Exceptions\ConsoleRefused;
use Plugins\PlatformConsole\Application\Contracts\CentralConnectionSource;
use Plugins\PlatformConsole\Domain\Tasks\TaskType;
use Plugins\PlatformConsole\Infrastructure\Persistence\CentralConnection;
use Plugins\PlatformConsole\Infrastructure\Persistence\TaskRepository;
use Plugins\PlatformConsole\Provider;
use Plugins\PlatformConsole\Tests\Support\BcryptHasher;
use Plugins\PlatformConsole\Tests\Support\FlakyPort;

/**
 * THE SEAMS. `module.json` against the Provider, the Provider against a real
 * container, and the published contract against what implements it.
 *
 * THE CONNECTION QUESTION, answered by a test rather than a comment: the request's
 * `DatabasePort` is bound TRANSIENTLY (a new object every `make()`, as the Database
 * plugin does). A repository that resolved it would write to the request's
 * database. Every test below resolves through a real ModuleContainer and then
 * reads BOTH databases.
 */
final class ContractWiringTest extends TestCase
{
    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return (array) json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/module.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array{central: MigratedSqlite, request: MigratedSqlite} */
    private function databases(): array
    {
        $dir = dirname(__DIR__, 2) . '/database/migrations';

        return ['central' => MigratedSqlite::migrated($dir, 'wiring-central'), 'request' => MigratedSqlite::migrated($dir, 'wiring-request')];
    }

    private function source(DatabasePort $central): CentralConnectionSource
    {
        return new class ($central) implements CentralConnectionSource {
            public function __construct(private readonly DatabasePort $port) {}

            public function database(): DatabasePort
            {
                return $this->port;
            }
        };
    }

    /**
     * A CoreContainer holding what OnDemandLoader would put there: the REQUEST's
     * port (transient), the hasher, the clock, and optionally the central source.
     */
    private function core(array $dbs, bool $withCentral = true, bool $withHasher = true): CoreContainer
    {
        $core = new CoreContainer();

        $requestPort = $dbs['request'];
        $core->instance(DatabasePort::class, $requestPort);
        if ($withHasher) {
            $core->instance(HashingPort::class, new BcryptHasher());
        }
        $core->instance(ClockPort::class, new \AlfacodeTeam\Ground\Fakes\FrozenClock('2026-11-13 09:00:00'));
        if ($withCentral) {
            $core->instance(CentralConnectionSource::class, $this->source($dbs['central']));
        }

        return $core;
    }

    /** A ModuleContainer with the Provider's bindings registered, in this module's scope. */
    private function module(CoreContainer $core): ModuleContainer
    {
        $container = new ModuleContainer($core);
        $container->setScope('platform.console');
        (new Provider())->register($container);

        return $container;
    }

    private function seat(MigratedSqlite $db, int $id = 1): void
    {
        $db->execute(
            'INSERT INTO a_elimu_super_admins (id, full_name, role, email, password_hash, status, created_at, updated_at)
             VALUES (:id, :n, :r, :e, :h, :s, 0, 0)',
            ['id' => $id, 'n' => 'Chef', 'r' => 'CEO', 'e' => 'chef@example.test', 'h' => (new BcryptHasher())->make('pw-test-one'), 's' => 'active'],
        );
    }

    #[Test]
    public function the_provider_mirrors_the_manifest(): void
    {
        $manifest = $this->manifest();
        $provider = new Provider();

        self::assertSame($manifest['solves'], $provider->solves());
        self::assertSame($manifest['requires'], $provider->requires());
        self::assertSame($manifest['exposes'], $provider->exposes());
        self::assertSame('platform-console', $manifest['name']);
        self::assertSame('platform.console', $manifest['solves']);
    }

    #[Test]
    public function the_manifest_declares_no_env_var_no_event_and_no_job(): void
    {
        $manifest = $this->manifest();

        self::assertSame([], $manifest['config'], 'every knob is a constant, not an environment variable');
        self::assertSame([], $manifest['emits']);
        self::assertSame([], $manifest['listens']);
        self::assertArrayNotHasKey('jobs', $manifest);
    }

    #[Test]
    public function the_login_route_is_not_declared_by_this_module(): void
    {
        foreach ($this->manifest()['routes'] as $route) {
            self::assertStringNotContainsString('login', strtolower($route['path']), 'the sign-in is the project\'s, not a route of this module');
        }
    }

    #[Test]
    public function every_declared_route_handler_exists_and_names_exactly_one_method(): void
    {
        foreach ($this->manifest()['routes'] as $route) {
            $parts = explode('@', (string) $route['handler']);
            self::assertCount(2, $parts, $route['name'] . ': a handler is Controller@method');
            [$class, $method] = $parts;
            self::assertTrue(class_exists($class), $route['name'] . ": {$class} does not exist");
            self::assertTrue(method_exists($class, $method), $route['name'] . ": {$class}::{$method} does not exist");
        }
    }

    #[Test]
    public function every_route_is_admin_faced_and_behind_the_auth_filter(): void
    {
        $manifest = $this->manifest();

        self::assertSame(['auth'], $manifest['routeFilters']);
        foreach ($manifest['routes'] as $route) {
            self::assertSame(['admin'], $route['faces'], $route['name']);
        }
    }

    #[Test]
    public function the_contract_is_one_shared_instance_within_a_request(): void
    {
        $dbs = $this->databases();
        $container = $this->module($this->core($dbs));

        self::assertSame($container->make(PlatformConsoleContract::class), $container->make(PlatformConsoleContract::class));
    }

    #[Test]
    public function the_transaction_manager_is_one_instance_over_the_central_connection(): void
    {
        $dbs = $this->databases();
        $container = $this->module($this->core($dbs));

        $first = $container->make(TransactionManager::class);
        self::assertSame($first, $container->make(TransactionManager::class), 'a second manager would count its own depth');

        $first->begin();
        try {
            self::assertTrue($dbs['central']->inTransaction(), 'the transaction is opened on the CENTRAL handle');
            self::assertFalse($dbs['request']->inTransaction(), 'and not on the request\'s');
        } finally {
            $first->rollback();
        }
    }

    #[Test]
    public function the_central_database_is_asked_for_once_per_request_so_one_handle_serves_everything(): void
    {
        $dbs = $this->databases();
        $asked = 0;
        $source = new class ($dbs['central'], $asked) implements CentralConnectionSource {
            public function __construct(private readonly DatabasePort $port, private int &$asked) {}

            public function database(): DatabasePort
            {
                $this->asked++;

                return $this->port;
            }
        };

        $core = $this->core($dbs, withCentral: false);
        $core->instance(CentralConnectionSource::class, $source);
        $container = $this->module($core);
        $this->seat($dbs['central']);

        $console = $container->make(PlatformConsoleContract::class);
        $console->operatorFor(Identity::asUser('1', '', ['super_admin']));
        $console->listTasks(Identity::asUser('1', '', ['super_admin']));
        $container->make(TransactionManager::class);

        self::assertSame(1, $asked, 'a transient binding would open a second handle per make()');
    }

    #[Test]
    public function the_central_connection_holder_is_not_resolvable_from_another_module(): void
    {
        $dbs = $this->databases();
        $container = $this->module($this->core($dbs));

        $container->setScope('some.other.module');

        $this->expectException(ScopeViolationException::class);
        $container->make(CentralConnection::class);
    }

    #[Test]
    public function the_repositories_are_internal_and_not_resolvable_from_outside(): void
    {
        $dbs = $this->databases();
        $container = $this->module($this->core($dbs));
        $container->setScope('some.other.module');

        $this->expectException(ScopeViolationException::class);
        $container->make(TaskRepository::class);
    }

    #[Test]
    public function a_console_write_lands_in_the_central_database_and_never_in_the_requests(): void
    {
        $dbs = $this->databases();
        $this->seat($dbs['central']);
        $container = $this->module($this->core($dbs));

        /** @var PlatformConsoleContract $console */
        $console = $container->make(PlatformConsoleContract::class);
        $console->createTask(
            Identity::asUser('1', '', ['super_admin']),
            new CreateTaskCommand('Tâche centrale', 'Une description', TaskType::Normal, null, []),
        );

        self::assertSame(1, (int) $dbs['central']->queryOne('SELECT COUNT(*) AS n FROM a_elimu_sa_tasks')['n']);
        self::assertSame(0, (int) $dbs['request']->queryOne('SELECT COUNT(*) AS n FROM a_elimu_sa_tasks')['n'], 'the request database holds no console row');
    }

    #[Test]
    public function a_seat_in_the_request_database_is_not_a_seat_for_the_console(): void
    {
        $dbs = $this->databases();
        $this->seat($dbs['request'], id: 5);
        $container = $this->module($this->core($dbs));

        $console = $container->make(PlatformConsoleContract::class);

        $this->expectException(ConsoleRefused::class);
        $console->operatorFor(Identity::asUser('5', '', ['super_admin']));
    }

    #[Test]
    public function without_a_bound_central_source_the_console_refuses_and_never_uses_the_request_port(): void
    {
        $dbs = $this->databases();
        $this->seat($dbs['request']);
        $container = $this->module($this->core($dbs, withCentral: false));

        // The refusal fires at RESOLUTION: the service's transaction manager is built
        // over the central connection, which asks the source for its database. The
        // first resolve is the first request, so it is refused before any call.
        try {
            $container->make(PlatformConsoleContract::class);
            self::fail('an unwired console must refuse to resolve');
        } catch (ConsoleRefused $e) {
            self::assertSame(503, $e->status);
        }
        self::assertSame(0, (int) $dbs['request']->queryOne('SELECT COUNT(*) AS n FROM a_elimu_sa_audit_log')['n'], 'nothing was written to the request database as a fallback');
    }

    #[Test]
    public function without_a_hashing_port_the_module_does_not_start(): void
    {
        $dbs = $this->databases();
        $container = $this->module($this->core($dbs, withHasher: false));

        $this->expectException(\Throwable::class);
        $container->make(PlatformConsoleContract::class);
    }

    #[Test]
    public function a_project_binding_of_the_central_source_is_kept_and_not_replaced_by_the_refusing_default(): void
    {
        $dbs = $this->databases();
        $container = new ModuleContainer($this->core($dbs));
        $container->setScope('platform.console');
        $container->bind(CentralConnectionSource::class, fn () => $this->source($dbs['central']));
        (new Provider())->register($container);

        $this->seat($dbs['central']);
        $console = $container->make(PlatformConsoleContract::class);

        self::assertSame(1, $console->operatorFor(Identity::asUser('1', '', ['super_admin']))->id);
    }

    #[Test]
    public function the_flaky_port_decorator_forwards_when_it_does_not_refuse(): void
    {
        // The decorator used by the other suites must be transparent, or a refusal
        // in them proves nothing about the decision under test.
        $dbs = $this->databases();
        $wrapped = new FlakyPort($dbs['central'], static fn (): bool => false);
        $this->seat($dbs['central']);

        self::assertSame(1, (int) $wrapped->queryOne('SELECT COUNT(*) AS n FROM a_elimu_super_admins')['n']);
        self::assertSame(0, $wrapped->refused);
    }
}
