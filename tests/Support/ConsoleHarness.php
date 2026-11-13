<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Support;

use AlfacodeTeam\Ground\Fakes\FrozenClock;
use AlfacodeTeam\Ground\Fakes\MigratedSqlite;
use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HashingPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use Plugins\PlatformConsole\Application\Services\ConsoleService;
use Plugins\PlatformConsole\Infrastructure\Persistence\AuditRepository;
use Plugins\PlatformConsole\Infrastructure\Persistence\BroadcastRepository;
use Plugins\PlatformConsole\Infrastructure\Persistence\CentralConnection;
use Plugins\PlatformConsole\Infrastructure\Persistence\OperatorRepository;
use Plugins\PlatformConsole\Infrastructure\Persistence\TaskRepository;

/**
 * A fully wired {@see ConsoleService} over a REAL, migrated SQLite database built
 * from `database/migrations/` (the central set, and only that set).
 *
 * `$central` is the central database. A second database can be passed as
 * `$request` to play the part of the request's tenant connection, which is how
 * the connection tests tell the two apart.
 *
 * Seats are written directly through the hasher, so the stored hash is a real
 * bcrypt hash that `authenticate()` must verify.
 */
final class ConsoleHarness
{
    public readonly MigratedSqlite $central;
    public readonly ConsoleService $service;
    public readonly FrozenClock $clock;
    public readonly BcryptHasher $hasher;

    public function __construct(
        string $at = '2026-11-13 09:00:00',
        ?DatabasePort $centralPort = null,
        ?string $prefix = null,
    ) {
        $this->central = MigratedSqlite::migrated(dirname(__DIR__, 2) . '/database/migrations', $prefix ?? 'console');
        $this->clock = new FrozenClock($at);
        $this->hasher = new BcryptHasher();

        $this->service = $this->serviceOver($centralPort ?? $this->central);
    }

    /** A service whose central connection is the given port. The same arrangement as `Provider::register()`. */
    public function serviceOver(DatabasePort $port, ?HashingPort $hasher = null): ConsoleService
    {
        $connection = new CentralConnection($port);

        return new ConsoleService(
            operators: new OperatorRepository($connection->db),
            tasks: new TaskRepository($connection->db),
            audit: new AuditRepository($connection->db),
            broadcasts: new BroadcastRepository($connection->db),
            transaction: new TransactionManager($connection->db),
            hasher: $hasher ?? $this->hasher,
            clock: $this->clock,
            db: $connection->db,
        );
    }

    /** Write a seat. Returns its id. */
    public function seat(
        int $id,
        string $email,
        string $password = 'correct horse battery',
        string $status = 'active',
        string $name = 'Opérateur',
        string $role = 'CEO',
    ): int {
        $this->central->execute(
            'INSERT INTO a_elimu_super_admins (id, full_name, role, email, password_hash, status, created_at, updated_at)
             VALUES (:id, :name, :role, :email, :hash, :status, :now, :now2)',
            [
                'id' => $id,
                'name' => $name,
                'role' => $role,
                'email' => strtolower($email),
                'hash' => $this->hasher->make($password),
                'status' => $status,
                'now' => 0,
                'now2' => 0,
            ],
        );

        return $id;
    }

    /** The identity a verified session carries: a userId naming a seat, and a claimed role. */
    public static function identityFor(int|string $seatId, array $roles = ['super_admin']): Identity
    {
        return new Identity((string) $seatId, '', $roles, [], 'session');
    }

    public static function guest(): Identity
    {
        return Identity::guest();
    }

    /** @return array<string, mixed>|null */
    public function row(string $table, int $id): ?array
    {
        return $this->central->queryOne("SELECT * FROM {$table} WHERE id = :id", ['id' => $id]);
    }

    public function count(string $table): int
    {
        return (int) ($this->central->queryOne("SELECT COUNT(*) AS n FROM {$table}")['n'] ?? 0);
    }

    public function audits(): array
    {
        return $this->central->query('SELECT * FROM a_elimu_sa_audit_log ORDER BY id ASC');
    }
}
