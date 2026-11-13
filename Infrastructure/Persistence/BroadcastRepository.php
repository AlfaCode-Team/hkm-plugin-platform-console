<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\PlatformConsole\API\DTO\BroadcastView;
use Plugins\PlatformConsole\Domain\Broadcast\BroadcastDraft;
use Plugins\PlatformConsole\Domain\Broadcast\DeliveryCounts;

/**
 * `super_admin_broadcasts` over the CENTRAL connection. There is no `school_id`:
 * a platform announcement is not a fact about one school (school-notifications
 * PORT.md §2 reached the same conclusion).
 */
final class BroadcastRepository
{
    public function __construct(
        private readonly DatabasePort $db,
    ) {}

    public function insert(BroadcastDraft $draft, int $sentById, string $sentByName, int $now): int
    {
        $this->db->execute(
            'INSERT INTO super_admin_broadcasts
                (sent_by_id, sent_by_name, title, body, audience_kind, audience_label, audience_json, parents, devices, pushed, failed, created_at)
             VALUES (:by, :name, :title, :body, :kind, :label, :json, :parents, 0, 0, 0, :now)',
            [
                'by' => $sentById,
                'name' => $sentByName,
                'title' => $draft->title,
                'body' => $draft->body,
                'kind' => $draft->audienceKind,
                'label' => $draft->audienceLabel,
                'json' => $draft->audienceJson,
                'parents' => $draft->parents,
                'now' => $now,
            ],
        );

        return (int) $this->db->lastInsertId('super_admin_broadcasts_id_seq');
    }

    public function settle(int $id, DeliveryCounts $counts): bool
    {
        return $this->db->execute(
            'UPDATE super_admin_broadcasts SET devices = :devices, pushed = :pushed, failed = :failed WHERE id = :id',
            ['devices' => $counts->devices, 'pushed' => $counts->pushed, 'failed' => $counts->failed, 'id' => $id],
        ) === 1;
    }

    /** @return list<BroadcastView> newest first */
    public function history(int $limit): array
    {
        $rows = $this->db->query(
            'SELECT id, sent_by_name, title, body, audience_kind, audience_label, parents, devices, pushed, failed, created_at
               FROM super_admin_broadcasts ORDER BY id DESC LIMIT ' . $limit,
        );

        return array_map(
            static fn (array $r): BroadcastView => new BroadcastView(
                id: (int) $r['id'],
                sentByName: (string) $r['sent_by_name'],
                title: (string) $r['title'],
                body: (string) $r['body'],
                audienceKind: (string) $r['audience_kind'],
                audienceLabel: (string) $r['audience_label'],
                parents: (int) $r['parents'],
                devices: (int) $r['devices'],
                pushed: (int) $r['pushed'],
                failed: (int) $r['failed'],
                createdAt: (int) $r['created_at'],
            ),
            $rows,
        );
    }
}
