<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\PlatformConsole\Domain\Operators\OperatorStatus;
use Plugins\PlatformConsole\Domain\Shared\Operator;

/**
 * `a_elimu_super_admins` over the CENTRAL connection. The row is read by
 * primary key on every console call, so a deactivated seat loses access on its
 * next request, not at the end of its session.
 *
 * The hash column is returned ONLY by {@see credentialByEmail()}, and only to
 * the authentication path. Every other read is a projection without it.
 */
final class OperatorRepository
{
    public function __construct(
        private readonly DatabasePort $db,
    ) {}

    public function findById(int $id): ?Operator
    {
        $row = $this->db->queryOne(
            'SELECT id, full_name, role, email, status FROM a_elimu_super_admins WHERE id = :id LIMIT 1',
            ['id' => $id],
        );

        return $row === null ? null : $this->operator($row);
    }

    public function credentialByEmail(string $email): ?OperatorCredential
    {
        $row = $this->db->queryOne(
            'SELECT id, full_name, role, email, status, password_hash FROM a_elimu_super_admins WHERE email = :email LIMIT 1',
            ['email' => $email],
        );

        if ($row === null) {
            return null;
        }

        return new OperatorCredential($this->operator($row), (string) $row['password_hash']);
    }

    public function touchLastLogin(int $id, int $now): void
    {
        $this->db->execute(
            'UPDATE a_elimu_super_admins SET last_login = :now WHERE id = :id',
            ['now' => $now, 'id' => $id],
        );
    }

    /** @param array<string, mixed> $row */
    private function operator(array $row): Operator
    {
        return new Operator(
            id: (int) $row['id'],
            name: (string) $row['full_name'],
            role: (string) $row['role'],
            email: (string) $row['email'],
            // An unknown status is NOT admitted. Fail closed rather than throw a 500
            // that some caller might catch as "no seat".
            status: OperatorStatus::tryFrom((string) $row['status']) ?? OperatorStatus::Inactive,
        );
    }
}
