<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\API\DTO\CreateTaskCommand;
use Plugins\PlatformConsole\API\DTO\PhaseInput;
use Plugins\PlatformConsole\Domain\Broadcast\BroadcastDraft;
use Plugins\PlatformConsole\Domain\Broadcast\DeliveryCounts;
use Plugins\PlatformConsole\Domain\Tasks\PhaseStatus;
use Plugins\PlatformConsole\Domain\Tasks\TaskAction;
use Plugins\PlatformConsole\Domain\Tasks\TaskType;
use Plugins\PlatformConsole\Tests\Support\ConsoleHarness;

/**
 * INVARIANTS of the stored data, asserted after real flows have run.
 *
 * Each invariant is a SQL query that must return no rows. The NEGATIVE CONTROL
 * at the end writes one deliberately wrong row per invariant and asserts each
 * query catches it: a query that can never match proves nothing.
 */
final class DataQualityTest extends TestCase
{
    private const LONG = 'Rédaction complète du compte rendu de travail effectué sur cette tâche.';

    private ConsoleHarness $h;

    protected function setUp(): void
    {
        $this->h = new ConsoleHarness('2026-11-13 09:00:00');
        $this->h->seat(1, 'chef@example.test', name: 'Chef', role: 'CEO');
        $this->h->seat(2, 'deuxieme@example.test', status: 'inactive');
        $chef = ConsoleHarness::identityFor(1);

        $done = $this->h->service->createTask($chef, new CreateTaskCommand('Terminée', 'd', TaskType::Normal, null, [new PhaseInput(0, 'P', 'p')]));
        $this->h->service->transitionTask($chef, $done->id, TaskAction::Start);
        $this->h->clock->travelSeconds(30);
        $this->h->service->transitionTask($chef, $done->id, TaskAction::Pause);
        $this->h->clock->travelSeconds(10);
        $this->h->service->transitionTask($chef, $done->id, TaskAction::Resume);
        $this->h->service->setPhaseStatus($chef, $done->phases[0]->id, PhaseStatus::Completed);
        $this->h->service->transitionTask($chef, $done->id, TaskAction::Complete, self::LONG);

        $urgent = $this->h->service->createTask($chef, new CreateTaskCommand('Urgente', 'd', TaskType::Emergency, $this->h->clock->timestamp() + 60, []));
        $this->h->service->transitionTask($chef, $urgent->id, TaskAction::Start);

        $withdrawn = $this->h->service->createTask($chef, new CreateTaskCommand('Retirée', 'd', TaskType::Normal, null, [new PhaseInput(0, 'Q', 'q')]));
        $this->h->service->withdrawTask($chef, $withdrawn->id, 'Créée par erreur, doublon');

        $id = $this->h->service->openBroadcast($chef, BroadcastDraft::of('Titre', 'Corps', 'all', 'Tous', '[]', 9));
        $this->h->service->settleBroadcast($chef, $id, DeliveryCounts::of(9, 8, 1));

        $this->h->service->authenticate('chef@example.test', 'correct horse battery');
        try {
            $this->h->service->authenticate('chef@example.test', 'mauvais');
        } catch (\Throwable) {
        }
    }

    protected function tearDown(): void
    {
        $this->h->central->discard();
    }

    /** @return array<string, string> invariant name => SQL that must return NO rows */
    private function invariants(): array
    {
        return [
            'stored status is one of the three stored values' => "SELECT id FROM a_elimu_sa_tasks WHERE status NOT IN ('pending','in_construction','completed')",
            'a completed task carries a report of the minimum length' => 'SELECT id FROM a_elimu_sa_tasks WHERE completed_at IS NOT NULL AND (completion_report IS NULL OR LENGTH(completion_report) < 20)',
            'status completed exactly when completed_at is set' => 'SELECT id FROM a_elimu_sa_tasks WHERE (status = \'completed\') <> (completed_at IS NOT NULL)',
            'a paused task has been started' => 'SELECT id FROM a_elimu_sa_tasks WHERE paused_at IS NOT NULL AND started_at IS NULL',
            'in_construction implies started' => "SELECT id FROM a_elimu_sa_tasks WHERE status = 'in_construction' AND started_at IS NULL",
            'every reference code is present and unique' => 'SELECT ref_code FROM a_elimu_sa_tasks WHERE ref_code IS NULL OR ref_code IN (SELECT ref_code FROM a_elimu_sa_tasks GROUP BY ref_code HAVING COUNT(*) > 1)',
            'every phase belongs to a task' => 'SELECT p.id FROM a_elimu_sa_task_phases p WHERE NOT EXISTS (SELECT 1 FROM a_elimu_sa_tasks t WHERE t.id = p.task_id)',
            'a phase is completed exactly when it has a completion time' => "SELECT id FROM a_elimu_sa_task_phases WHERE (status = 'completed') <> (completed_at IS NOT NULL)",
            'a withdrawn task has a reason of the minimum length' => 'SELECT id FROM a_elimu_sa_tasks WHERE withdrawn_at IS NOT NULL AND (withdrawn_reason IS NULL OR LENGTH(withdrawn_reason) < 10)',
            'a withdrawn task names who withdrew it' => 'SELECT id FROM a_elimu_sa_tasks WHERE withdrawn_at IS NOT NULL AND withdrawn_by IS NULL',
            'every seat e-mail is stored lower-case' => 'SELECT id FROM a_elimu_super_admins WHERE email <> LOWER(email)',
            'every seat credential is a bcrypt hash' => "SELECT id FROM a_elimu_super_admins WHERE password_hash NOT LIKE '\$2y\$%'",
            'every audit row names a known action' => "SELECT id FROM a_elimu_sa_audit_log WHERE action NOT IN ('LOGIN_SUCCESS','LOGIN_FAIL','LOGIN_INACTIVE','ACCESS_DENIED','TASK_CREATED','TASK_UPDATED','TASK_WITHDRAWN','TASK_PHASE','TASK_START','TASK_PAUSE','TASK_RESUME','TASK_COMPLETE','TASK_REOPEN','BROADCAST_OPENED','BROADCAST_SETTLED')",
            'every audit row names its actor' => "SELECT id FROM a_elimu_sa_audit_log WHERE actor IS NULL OR actor = ''",
            'an announcement reached at least one parent' => 'SELECT id FROM super_admin_broadcasts WHERE parents < 1',
            'no delivery count is negative' => 'SELECT id FROM super_admin_broadcasts WHERE devices < 0 OR pushed < 0 OR failed < 0',
            'every announcement names a sender' => 'SELECT id FROM super_admin_broadcasts WHERE sent_by_id IS NULL OR sent_by_id < 1',
        ];
    }

    #[Test]
    public function every_invariant_holds_after_the_flows(): void
    {
        $violations = [];
        foreach ($this->invariants() as $name => $sql) {
            $rows = $this->h->central->query($sql);
            if ($rows !== []) {
                $violations[$name] = array_column($rows, array_key_first($rows[0]));
            }
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function the_fixture_exercised_what_the_invariants_describe(): void
    {
        self::assertSame(3, $this->h->count('a_elimu_sa_tasks'));
        self::assertSame(1, (int) $this->h->central->queryOne("SELECT COUNT(*) AS n FROM a_elimu_sa_tasks WHERE withdrawn_at IS NOT NULL")['n']);
        self::assertSame(1, (int) $this->h->central->queryOne("SELECT COUNT(*) AS n FROM a_elimu_sa_tasks WHERE status = 'completed'")['n']);
        self::assertGreaterThan(0, $this->h->count('a_elimu_sa_audit_log'));
    }

    #[Test]
    public function the_negative_control_proves_each_invariant_can_fail(): void
    {
        // One wrong row per invariant, each caught by THAT invariant by name, so a
        // control cannot be "caught" by an unrelated query.
        $controls = [
            'stored status is one of the three stored values' => "UPDATE a_elimu_sa_tasks SET status = 'risk' WHERE id = 3",
            'a completed task carries a report of the minimum length' => "UPDATE a_elimu_sa_tasks SET completion_report = 'trop court' WHERE completed_at IS NOT NULL",
            'status completed exactly when completed_at is set' => 'UPDATE a_elimu_sa_tasks SET completed_at = 5 WHERE status <> \'completed\'',
            'a paused task has been started' => 'UPDATE a_elimu_sa_tasks SET started_at = NULL, paused_at = 9 WHERE id = 1',
            'in_construction implies started' => "UPDATE a_elimu_sa_tasks SET started_at = NULL WHERE status = 'in_construction'",
            'every reference code is present and unique' => 'UPDATE a_elimu_sa_tasks SET ref_code = NULL WHERE id = 3',
            'every phase belongs to a task' => "INSERT INTO a_elimu_sa_task_phases (task_id, title, description, status, position, created_at) VALUES (999, 'x', 'y', 'pending', 0, 0)",
            'a phase is completed exactly when it has a completion time' => "UPDATE a_elimu_sa_task_phases SET completed_at = NULL WHERE status = 'completed'",
            'a withdrawn task has a reason of the minimum length' => "UPDATE a_elimu_sa_tasks SET withdrawn_reason = 'x' WHERE withdrawn_at IS NOT NULL",
            'a withdrawn task names who withdrew it' => 'UPDATE a_elimu_sa_tasks SET withdrawn_by = NULL WHERE withdrawn_at IS NOT NULL',
            'every seat e-mail is stored lower-case' => "UPDATE a_elimu_super_admins SET email = 'MIXED@Example.test' WHERE id = 1",
            'every seat credential is a bcrypt hash' => "UPDATE a_elimu_super_admins SET password_hash = 'plaintext' WHERE id = 1",
            'every audit row names a known action' => "INSERT INTO a_elimu_sa_audit_log (admin_id, actor, action, detail, ip, created_at) VALUES (1, 'operator:1', 'SOMETHING_ELSE', '', NULL, 0)",
            'every audit row names its actor' => "INSERT INTO a_elimu_sa_audit_log (admin_id, actor, action, detail, ip, created_at) VALUES (1, '', 'TASK_START', '', NULL, 0)",
            'an announcement reached at least one parent' => 'UPDATE super_admin_broadcasts SET parents = 0',
            'no delivery count is negative' => 'UPDATE super_admin_broadcasts SET failed = -1',
            'every announcement names a sender' => 'UPDATE super_admin_broadcasts SET sent_by_id = 0',
        ];

        self::assertSame(array_keys($this->invariants()), array_keys($controls), 'every invariant has its control');

        foreach ($controls as $name => $statement) {
            // A fresh database per control, so each wrong row is the only violation.
            $h = new ConsoleHarness('2026-11-13 09:00:00', null, 'control');
            $this->seedMinimal($h);
            $h->central->execute($statement);

            $rows = $h->central->query($this->invariants()[$name]);
            $h->central->discard();

            self::assertNotSame([], $rows, "the invariant '{$name}' does not catch its own control: {$statement}");
        }
    }

    private function seedMinimal(ConsoleHarness $h): void
    {
        $h->seat(1, 'chef@example.test');
        $chef = ConsoleHarness::identityFor(1);
        $h->service->createTask($chef, new CreateTaskCommand('A', 'a', TaskType::Normal, null, []));
        $h->service->createTask($chef, new CreateTaskCommand('B', 'b', TaskType::Emergency, $h->clock->timestamp() + 60, []));
        $h->service->createTask($chef, new CreateTaskCommand('C', 'c', TaskType::Normal, null, [new PhaseInput(0, 'P', 'p')]));
        $h->service->transitionTask($chef, 1, TaskAction::Start);
        $h->service->transitionTask($chef, 3, TaskAction::Start);
        $h->service->transitionTask($chef, 3, TaskAction::Pause);
        $h->service->transitionTask($chef, 3, TaskAction::Resume);
        $h->service->transitionTask($chef, 3, TaskAction::Complete, self::LONG);
        $h->service->setPhaseStatus($chef, 1, PhaseStatus::Completed);
        $h->service->withdrawTask($chef, 2, 'Créée par erreur, doublon');
        $h->service->openBroadcast($chef, BroadcastDraft::of('T', 'B', 'all', 'L', '[]', 3));
        $h->service->authenticate('chef@example.test', 'correct horse battery');
    }
}
