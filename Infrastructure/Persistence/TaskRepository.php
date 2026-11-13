<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\PlatformConsole\API\DTO\PhaseInput;
use Plugins\PlatformConsole\Domain\Tasks\PhaseStatus;
use Plugins\PlatformConsole\Domain\Tasks\TaskState;
use Plugins\PlatformConsole\Domain\Tasks\TaskType;

/**
 * `a_elimu_sa_tasks` and `a_elimu_sa_task_phases` over the CENTRAL connection.
 *
 * Every write that depends on the current state is a compare-and-set on
 * `revision`: `WHERE id = :id AND revision = :seen`. The legacy read a row, decided,
 * then wrote with no lock and no check (`public/admin_dash/ajax/update_task_status.php:58-82`), so two
 * "start" requests could both pass. Here the second write matches zero rows and
 * the caller is told the task changed under it.
 */
final class TaskRepository
{
    public function __construct(
        private readonly DatabasePort $db,
    ) {}

    /** @return list<TaskRecord> every task not withdrawn, phases attached, board order NOT applied */
    public function openRecords(): array
    {
        $rows = $this->db->query(
            'SELECT t.*, sa.full_name AS author_name FROM a_elimu_sa_tasks t
               LEFT JOIN a_elimu_super_admins sa ON sa.id = t.created_by
              WHERE t.withdrawn_at IS NULL
              ORDER BY t.id ASC',
        );

        $phases = $this->phasesByTask();
        $out = [];
        foreach ($rows as $row) {
            $out[] = $this->record($row, $phases[(int) $row['id']] ?? []);
        }

        return $out;
    }

    public function find(int $id): ?TaskRecord
    {
        $row = $this->db->queryOne(
            'SELECT t.*, sa.full_name AS author_name FROM a_elimu_sa_tasks t
               LEFT JOIN a_elimu_super_admins sa ON sa.id = t.created_by
              WHERE t.id = :id LIMIT 1',
            ['id' => $id],
        );

        if ($row === null) {
            return null;
        }

        return $this->record($row, $this->phasesOf($id));
    }

    public function insert(string $title, string $description, TaskType $type, ?int $deadlineAt, int $createdBy, int $now): int
    {
        $this->db->execute(
            'INSERT INTO a_elimu_sa_tasks
                (title, description, task_type, status, deadline_at, paused_seconds, created_by, created_at, updated_at, revision)
             VALUES (:title, :description, :type, :status, :deadline, 0, :by, :now, :now2, 0)',
            [
                'title' => $title,
                'description' => $description,
                'type' => $type->value,
                'status' => 'pending',
                'deadline' => $deadlineAt,
                'by' => $createdBy,
                'now' => $now,
                'now2' => $now,
            ],
        );

        $id = (int) $this->db->lastInsertId('a_elimu_sa_tasks_id_seq');

        $this->db->execute(
            'UPDATE a_elimu_sa_tasks SET ref_code = :ref WHERE id = :id',
            ['ref' => \Plugins\PlatformConsole\Domain\Tasks\TaskRules::refCode((int) date('Y', $now), $id), 'id' => $id],
        );

        return $id;
    }

    /** Compare-and-set on the fields a board edit changes. False = the row moved. */
    public function updateCore(int $id, int $seenRevision, string $title, string $description, TaskType $type, ?int $deadlineAt, int $now): bool
    {
        return $this->db->execute(
            'UPDATE a_elimu_sa_tasks
                SET title = :title, description = :description, task_type = :type,
                    deadline_at = :deadline, updated_at = :now, revision = revision + 1
              WHERE id = :id AND revision = :seen AND withdrawn_at IS NULL',
            [
                'title' => $title,
                'description' => $description,
                'type' => $type->value,
                'deadline' => $deadlineAt,
                'now' => $now,
                'id' => $id,
                'seen' => $seenRevision,
            ],
        ) === 1;
    }

    /** Compare-and-set on the workflow state. False = another write landed first. */
    public function saveState(int $id, int $seenRevision, TaskState $next, int $now): bool
    {
        return $this->db->execute(
            'UPDATE a_elimu_sa_tasks
                SET status = :status, started_at = :started, paused_at = :paused,
                    paused_seconds = :banked, completed_at = :completed,
                    completion_report = :report, updated_at = :now, revision = revision + 1
              WHERE id = :id AND revision = :seen AND withdrawn_at IS NULL',
            [
                'status' => $next->storedStatus()->value,
                'started' => $next->startedAt,
                'paused' => $next->pausedAt,
                'banked' => $next->pausedSeconds,
                'completed' => $next->completedAt,
                'report' => $next->completionReport,
                'now' => $now,
                'id' => $id,
                'seen' => $seenRevision,
            ],
        ) === 1;
    }

    /**
     * Withdraw: set the three columns; delete nothing. Compare-and-set on revision
     * so a concurrent edit is not silently overwritten by a withdrawal.
     */
    public function withdraw(int $id, int $seenRevision, int $byOperatorId, string $reason, int $now): bool
    {
        return $this->db->execute(
            'UPDATE a_elimu_sa_tasks
                SET withdrawn_at = :now, withdrawn_by = :by, withdrawn_reason = :reason,
                    updated_at = :now2, revision = revision + 1
              WHERE id = :id AND revision = :seen AND withdrawn_at IS NULL',
            ['now' => $now, 'by' => $byOperatorId, 'reason' => $reason, 'now2' => $now, 'id' => $id, 'seen' => $seenRevision],
        ) === 1;
    }

    /**
     * Make the stored phases match the submitted ones: existing ids are updated
     * in place and keep their completion, new ids are inserted, and phases not
     * submitted are removed. Scoped to the task, so a phase id from another task
     * cannot be rewritten through this one.
     *
     * @param list<PhaseInput> $phases
     */
    public function syncPhases(int $taskId, array $phases, int $now): void
    {
        $kept = [];
        foreach ($phases as $position => $phase) {
            if ($phase->id > 0) {
                $this->db->execute(
                    'UPDATE a_elimu_sa_task_phases SET title = :title, description = :description, position = :position
                      WHERE id = :id AND task_id = :task',
                    ['title' => $phase->title, 'description' => $phase->description, 'position' => $position, 'id' => $phase->id, 'task' => $taskId],
                );
                $kept[] = $phase->id;
            } else {
                $this->db->execute(
                    'INSERT INTO a_elimu_sa_task_phases (task_id, title, description, status, position, created_at)
                     VALUES (:task, :title, :description, :status, :position, :now)',
                    ['task' => $taskId, 'title' => $phase->title, 'description' => $phase->description,
                        'status' => PhaseStatus::Pending->value, 'position' => $position, 'now' => $now],
                );
                $kept[] = (int) $this->db->lastInsertId('a_elimu_sa_task_phases_id_seq');
            }
        }

        if ($kept === []) {
            $this->db->execute('DELETE FROM a_elimu_sa_task_phases WHERE task_id = :task', ['task' => $taskId]);

            return;
        }

        $marks = implode(',', array_fill(0, count($kept), '?'));
        $this->db->execute(
            "DELETE FROM a_elimu_sa_task_phases WHERE task_id = ? AND id NOT IN ($marks)",
            [$taskId, ...$kept],
        );
    }

    /** @return array{id:int,task_id:int,status:string}|null */
    public function findPhase(int $phaseId): ?array
    {
        $row = $this->db->queryOne(
            'SELECT id, task_id, status FROM a_elimu_sa_task_phases WHERE id = :id LIMIT 1',
            ['id' => $phaseId],
        );

        return $row === null ? null : ['id' => (int) $row['id'], 'task_id' => (int) $row['task_id'], 'status' => (string) $row['status']];
    }

    public function setPhase(int $phaseId, PhaseStatus $status, int $now): void
    {
        $this->db->execute(
            'UPDATE a_elimu_sa_task_phases
                SET status = :status, completed_at = :completed
              WHERE id = :id',
            [
                'status' => $status->value,
                'completed' => $status === PhaseStatus::Completed ? $now : null,
                'id' => $phaseId,
            ],
        );
    }

    /** @return list<PhaseRecord> */
    private function phasesOf(int $taskId): array
    {
        $rows = $this->db->query(
            'SELECT id, task_id, title, description, status, position, completed_at
               FROM a_elimu_sa_task_phases WHERE task_id = :task ORDER BY position ASC, id ASC',
            ['task' => $taskId],
        );

        return array_map(fn (array $r): PhaseRecord => $this->phase($r), $rows);
    }

    /** @return array<int, list<PhaseRecord>> */
    private function phasesByTask(): array
    {
        $by = [];
        foreach ($this->db->query('SELECT id, task_id, title, description, status, position, completed_at FROM a_elimu_sa_task_phases ORDER BY position ASC, id ASC') as $r) {
            $by[(int) $r['task_id']][] = $this->phase($r);
        }

        return $by;
    }

    /** @param array<string, mixed> $r */
    private function phase(array $r): PhaseRecord
    {
        return new PhaseRecord(
            id: (int) $r['id'],
            taskId: (int) $r['task_id'],
            title: (string) $r['title'],
            description: (string) $r['description'],
            status: PhaseStatus::tryFrom((string) $r['status']) ?? PhaseStatus::Pending,
            position: (int) $r['position'],
            completedAt: $r['completed_at'] === null ? null : (int) $r['completed_at'],
        );
    }

    /**
     * @param array<string, mixed> $r
     * @param list<PhaseRecord>    $phases
     */
    private function record(array $r, array $phases): TaskRecord
    {
        return new TaskRecord(
            id: (int) $r['id'],
            refCode: (string) ($r['ref_code'] ?? ''),
            title: (string) $r['title'],
            description: (string) ($r['description'] ?? ''),
            state: new TaskState(
                type: TaskType::from((string) $r['task_type']),
                deadlineAt: $r['deadline_at'] === null ? null : (int) $r['deadline_at'],
                startedAt: $r['started_at'] === null ? null : (int) $r['started_at'],
                pausedAt: $r['paused_at'] === null ? null : (int) $r['paused_at'],
                pausedSeconds: (int) $r['paused_seconds'],
                completedAt: $r['completed_at'] === null ? null : (int) $r['completed_at'],
                completionReport: $r['completion_report'] === null ? null : (string) $r['completion_report'],
            ),
            createdAt: (int) $r['created_at'],
            createdBy: $r['created_by'] === null ? null : (int) $r['created_by'],
            author: $r['author_name'] ?? null,
            revision: (int) $r['revision'],
            withdrawn: $r['withdrawn_at'] !== null,
            phases: $phases,
        );
    }
}
