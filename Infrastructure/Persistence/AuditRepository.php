<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\PlatformConsole\API\DTO\AuditView;

/**
 * `a_elimu_sa_audit_log` over the CENTRAL connection.
 *
 * `record()` THROWS when the row cannot be written. The legacy writer caught
 * every error and returned (`public/admin_dash/ajax/_tasks_common.php:75-77`, `public/admin_dash/ajax/auth.php:37-39`), so a
 * lost audit row looked identical to a written one. Here the caller decides what
 * a lost row means, and the console's answer is to refuse the action.
 */
final class AuditRepository
{
    public function __construct(
        private readonly DatabasePort $db,
    ) {}

    public function record(?int $operatorId, string $actor, string $action, string $detail, ?string $ip, int $now): void
    {
        $this->db->execute(
            'INSERT INTO a_elimu_sa_audit_log (admin_id, actor, action, detail, ip, created_at)
             VALUES (:admin, :actor, :action, :detail, :ip, :now)',
            [
                'admin' => $operatorId,
                'actor' => $actor,
                'action' => $action,
                'detail' => $detail,
                'ip' => $ip,
                'now' => $now,
            ],
        );
    }

    /** @return list<AuditView> newest first */
    public function recent(int $limit): array
    {
        $rows = $this->db->query(
            'SELECT id, actor, action, detail, ip, created_at FROM a_elimu_sa_audit_log
              ORDER BY id DESC LIMIT ' . $limit,
        );

        return array_map(
            static fn (array $r): AuditView => new AuditView(
                id: (int) $r['id'],
                actor: (string) $r['actor'],
                action: (string) $r['action'],
                detail: (string) $r['detail'],
                ip: $r['ip'] === null ? null : (string) $r['ip'],
                createdAt: (int) $r['created_at'],
            ),
            $rows,
        );
    }
}
