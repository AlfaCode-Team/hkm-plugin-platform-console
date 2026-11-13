<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\API\DTO\CreateTaskCommand;
use Plugins\PlatformConsole\API\DTO\PhaseInput;
use Plugins\PlatformConsole\API\Exceptions\ConsoleRefused;
use Plugins\PlatformConsole\Domain\Tasks\PhaseStatus;
use Plugins\PlatformConsole\Domain\Tasks\TaskAction;
use Plugins\PlatformConsole\Domain\Tasks\TaskType;
use Plugins\PlatformConsole\Tests\Support\ConsoleHarness;
use Plugins\PlatformConsole\Tests\Support\FlakyPort;

/**
 * The task board, end to end over a real migrated database.
 */
final class TaskFlowTest extends TestCase
{
    private const LONG = 'Rédaction complète du compte rendu de travail effectué sur cette tâche.';

    private ConsoleHarness $h;

    protected function setUp(): void
    {
        $this->h = new ConsoleHarness('2026-11-13 09:00:00');
        $this->h->seat(1, 'chef@example.test');
        $this->chef = ConsoleHarness::identityFor(1);
    }

    protected function tearDown(): void
    {
        $this->h->central->discard();
    }

    private \AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity $chef;

    private function command(string $title = 'Préparer la rentrée', TaskType $type = TaskType::Normal, ?int $deadline = null, array $phases = []): CreateTaskCommand
    {
        return new CreateTaskCommand($title, 'Description de la tâche', $type, $deadline, $phases);
    }

    private function now(): int
    {
        return $this->h->clock->timestamp();
    }

    #[Test]
    public function a_task_is_created_with_its_phases_and_a_reference_derived_from_its_id(): void
    {
        $view = $this->h->service->createTask($this->chef, $this->command(phases: [
            new PhaseInput(0, 'Inventaire', 'Compter le matériel'),
            new PhaseInput(0, 'Paiement', 'Régler les fournisseurs'),
        ]));

        self::assertSame(1, $view->id);
        self::assertSame('TSK-2026-0001', $view->refCode);
        self::assertSame('pending', $view->status);
        self::assertSame(['Inventaire', 'Paiement'], array_map(static fn ($p) => $p->title, $view->phases));
        self::assertSame(0, $view->phases[0]->position);
        self::assertSame(1, $view->phases[1]->position);
    }

    #[Test]
    public function the_author_is_the_seat_that_created_it_not_a_typed_value(): void
    {
        $view = $this->h->service->createTask($this->chef, $this->command());

        self::assertSame('Opérateur', $view->author);
        self::assertSame(1, $this->h->row('a_elimu_sa_tasks', $view->id)['created_by']);
    }

    #[Test]
    public function an_emergency_without_a_deadline_is_refused_and_nothing_is_written(): void
    {
        $this->expectException(ConsoleRefused::class);
        $this->expectExceptionMessage("Une tâche d'urgence doit avoir une échéance.");

        try {
            $this->h->service->createTask($this->chef, $this->command(type: TaskType::Emergency));
        } finally {
            self::assertSame(0, $this->h->count('a_elimu_sa_tasks'));
        }
    }

    #[Test]
    public function a_half_filled_phase_is_refused_and_a_malformed_request_writes_no_audit_row(): void
    {
        try {
            $this->h->service->createTask($this->chef, $this->command(phases: [new PhaseInput(0, 'Titre seul', '')]));
            self::fail('a half-filled phase must be refused');
        } catch (ConsoleRefused $e) {
            self::assertSame(422, $e->status);
        }

        self::assertSame(0, $this->h->count('a_elimu_sa_tasks'));
        self::assertSame([], $this->h->audits(), 'validation happens before the audit row: a malformed request is not an action');
    }

    #[Test]
    public function a_blank_phase_is_dropped_not_stored(): void
    {
        $view = $this->h->service->createTask($this->chef, $this->command(phases: [new PhaseInput(0, '  ', ' ')]));

        self::assertSame([], $view->phases);
    }

    #[Test]
    public function an_update_keeps_a_kept_phase_and_its_completion_and_removes_one_not_submitted(): void
    {
        $created = $this->h->service->createTask($this->chef, $this->command(phases: [
            new PhaseInput(0, 'Garder', 'Cette phase reste'),
            new PhaseInput(0, 'Retirer', 'Cette phase disparaît'),
        ]));
        $this->h->service->setPhaseStatus($this->chef, $created->phases[0]->id, PhaseStatus::Completed);

        $updated = $this->h->service->updateTask($this->chef, $created->id, $this->command(phases: [
            new PhaseInput($created->phases[0]->id, 'Garder (renommée)', 'Cette phase reste'),
        ]));

        self::assertCount(1, $updated->phases);
        self::assertSame('Garder (renommée)', $updated->phases[0]->title);
        self::assertSame('completed', $updated->phases[0]->status, 'a kept phase keeps its completion');
    }

    #[Test]
    public function an_update_cannot_rewrite_a_phase_that_belongs_to_another_task(): void
    {
        $a = $this->h->service->createTask($this->chef, $this->command('A', phases: [new PhaseInput(0, 'Phase A', 'desc A')]));
        $b = $this->h->service->createTask($this->chef, $this->command('B'));

        $this->h->service->updateTask($this->chef, $b->id, $this->command('B', phases: [new PhaseInput($a->phases[0]->id, 'Volée', 'desc')]));

        self::assertSame('Phase A', $this->h->row('a_elimu_sa_task_phases', $a->phases[0]->id)['title'], 'the phase of task A is untouched');
    }

    #[Test]
    public function the_workflow_runs_start_pause_resume_complete_and_reopen_with_the_pause_banked(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command());

        $started = $this->h->service->transitionTask($this->chef, $task->id, TaskAction::Start);
        self::assertSame('in_construction', $started->status);
        self::assertSame($this->now(), $started->startedAt);

        $this->h->clock->travelSeconds(100);
        $this->h->service->transitionTask($this->chef, $task->id, TaskAction::Pause);

        $this->h->clock->travelSeconds(50);
        $resumed = $this->h->service->transitionTask($this->chef, $task->id, TaskAction::Resume);
        self::assertSame(50, $resumed->pausedSeconds, 'the 50 s of pause is banked; the 100 s before it is working time, not pause');

        $done = $this->h->service->transitionTask($this->chef, $task->id, TaskAction::Complete, self::LONG);
        self::assertSame('completed', $done->status);
        self::assertSame(self::LONG, $done->report);

        $reopened = $this->h->service->transitionTask($this->chef, $task->id, TaskAction::Reopen);
        self::assertSame('in_construction', $reopened->status);
        self::assertSame(self::LONG, $reopened->report, 'reopening keeps the report');
    }

    #[Test]
    public function a_short_completion_report_is_refused_and_the_task_is_unchanged(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command());
        $this->h->service->transitionTask($this->chef, $task->id, TaskAction::Start);

        try {
            $this->h->service->transitionTask($this->chef, $task->id, TaskAction::Complete, 'trop court');
            self::fail('a short report must be refused');
        } catch (ConsoleRefused $e) {
            self::assertSame(422, $e->status);
        }

        self::assertNull($this->h->row('a_elimu_sa_tasks', $task->id)['completed_at']);
    }

    #[Test]
    public function an_overdue_emergency_shows_risk_and_a_read_writes_nothing(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command(type: TaskType::Emergency, deadline: $this->now() + 60));
        $before = $this->h->row('a_elimu_sa_tasks', $task->id);

        $this->h->clock->travelSeconds(120);
        $board = $this->h->service->listTasks($this->chef);

        self::assertSame('risk', $board[0]->status);
        self::assertSame($before, $this->h->row('a_elimu_sa_tasks', $task->id), 'a read must not write: RISK is derived, not swept');
    }

    #[Test]
    public function moving_the_deadline_into_the_future_clears_the_risk(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command(type: TaskType::Emergency, deadline: $this->now() - 10));
        self::assertSame('risk', $this->h->service->listTasks($this->chef)[0]->status);

        $this->h->service->updateTask($this->chef, $task->id, $this->command(type: TaskType::Emergency, deadline: $this->now() + 3600));

        self::assertSame('pending', $this->h->service->listTasks($this->chef)[0]->status);
    }

    #[Test]
    public function the_board_orders_risk_first_and_finished_last(): void
    {
        $done = $this->h->service->createTask($this->chef, $this->command('Terminée'));
        $this->h->service->transitionTask($this->chef, $done->id, TaskAction::Complete, self::LONG);
        $this->h->service->createTask($this->chef, $this->command('Normale', deadline: $this->now() + 10_000));
        $this->h->service->createTask($this->chef, $this->command('Sans échéance'));
        $this->h->service->createTask($this->chef, $this->command('Urgence', type: TaskType::Emergency, deadline: $this->now() - 5));

        $titles = array_map(static fn ($t) => $t->title, $this->h->service->listTasks($this->chef));

        // Risk first, then the nearest deadline, then no deadline, then finished last.
        self::assertSame(['Urgence', 'Normale', 'Sans échéance', 'Terminée'], $titles);
    }

    #[Test]
    public function withdrawing_a_task_keeps_its_row_its_phases_and_its_report(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command(phases: [new PhaseInput(0, 'Une', 'phase une')]));
        $this->h->service->transitionTask($this->chef, $task->id, TaskAction::Start);
        $this->h->service->transitionTask($this->chef, $task->id, TaskAction::Complete, self::LONG);

        $this->h->service->withdrawTask($this->chef, $task->id, 'Créée par erreur, doublon');

        $row = $this->h->row('a_elimu_sa_tasks', $task->id);
        self::assertNotNull($row, 'the row is kept');
        self::assertNotNull($row['withdrawn_at']);
        self::assertSame(self::LONG, $row['completion_report'], 'the report is kept');
        self::assertCount(1, $this->h->central->query('SELECT id FROM a_elimu_sa_task_phases WHERE task_id = :t', ['t' => $task->id]));
        self::assertSame([], $this->h->service->listTasks($this->chef), 'the board stops showing it');
    }

    #[Test]
    public function a_withdrawn_task_refuses_every_transition_and_a_second_withdrawal(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command());
        $this->h->service->withdrawTask($this->chef, $task->id, 'Créée par erreur, doublon');

        $e = $this->refusal(fn () => $this->h->service->transitionTask($this->chef, $task->id, TaskAction::Start));
        self::assertSame(409, $e->status);
        self::assertStringContainsString('retirée', $e->getMessage(), 'refused because it is withdrawn, not because a write lost a race');

        $e = $this->refusal(fn () => $this->h->service->withdrawTask($this->chef, $task->id, 'encore une raison longue'));
        self::assertSame(409, $e->status);
        self::assertStringContainsString('déjà retirée', $e->getMessage());
    }

    #[Test]
    public function a_withdrawal_needs_a_reason_of_ten_characters(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command());

        $e = $this->refusal(fn () => $this->h->service->withdrawTask($this->chef, $task->id, 'court'));

        self::assertSame(422, $e->status);
        self::assertNull($this->h->row('a_elimu_sa_tasks', $task->id)['withdrawn_at']);
    }

    #[Test]
    public function a_phase_toggles_when_no_status_is_given_and_is_set_when_one_is(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command(phases: [new PhaseInput(0, 'P', 'desc')]));
        $phase = $task->phases[0]->id;

        $toggled = $this->h->service->setPhaseStatus($this->chef, $phase);
        self::assertSame('completed', $toggled->phases[0]->status);

        $toggledBack = $this->h->service->setPhaseStatus($this->chef, $phase);
        self::assertSame('pending', $toggledBack->phases[0]->status);

        $explicit = $this->h->service->setPhaseStatus($this->chef, $phase, PhaseStatus::Completed);
        self::assertSame('completed', $explicit->phases[0]->status);
    }

    #[Test]
    public function a_task_changed_between_the_read_and_the_write_is_refused_with_a_conflict(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command());

        // A concurrent writer bumps the revision in the window between the
        // service's read and its compare-and-set write.
        $racing = new FlakyPort(
            $this->h->central,
            static fn (): bool => false,
            function (string $sql) use (&$racing, $task): void {
                static $raced = false;
                if ($raced || ! str_contains($sql, 'UPDATE a_elimu_sa_tasks') || ! str_contains($sql, 'revision = revision + 1')) {
                    return;
                }
                $raced = true;
                $this->h->central->execute('UPDATE a_elimu_sa_tasks SET revision = revision + 1 WHERE id = :id', ['id' => $task->id]);
            },
        );
        $service = $this->h->serviceOver($racing);

        $e = $this->refusal(fn () => $service->transitionTask($this->chef, $task->id, TaskAction::Start));

        self::assertSame(409, $e->status, 'the stale write matched zero rows and was not applied');
        self::assertNull($this->h->row('a_elimu_sa_tasks', $task->id)['started_at']);
    }

    #[Test]
    public function an_edit_that_lost_a_race_is_refused_with_a_conflict_and_overwrites_nothing(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command('Original'));

        $racing = new FlakyPort(
            $this->h->central,
            static fn (): bool => false,
            function (string $sql) use ($task): void {
                static $raced = false;
                if ($raced || ! str_contains($sql, 'SET title = :title')) {
                    return;
                }
                $raced = true;
                $this->h->central->execute('UPDATE a_elimu_sa_tasks SET revision = revision + 1 WHERE id = :id', ['id' => $task->id]);
            },
        );
        $service = $this->h->serviceOver($racing);

        $e = $this->refusal(fn () => $service->updateTask($this->chef, $task->id, $this->command('Écrasée')));

        self::assertSame(409, $e->status);
        self::assertSame('Original', $this->h->row('a_elimu_sa_tasks', $task->id)['title']);
    }

    #[Test]
    public function the_action_is_recorded_before_it_takes_effect_even_when_the_effect_then_fails(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command());

        $failing = new FlakyPort($this->h->central, static fn (string $sql): bool => str_contains($sql, 'UPDATE a_elimu_sa_tasks') && str_contains($sql, 'revision = revision + 1'));
        $service = $this->h->serviceOver($failing);

        try {
            $service->transitionTask($this->chef, $task->id, TaskAction::Start);
            self::fail('the failing write must surface');
        } catch (\RuntimeException $e) {
            self::assertSame('FlakyPort: refused statement', $e->getMessage());
        }

        self::assertContains('TASK_START', array_column($this->h->audits(), 'action'), 'an attempt that fails is still an attempt');
        self::assertNull($this->h->row('a_elimu_sa_tasks', $task->id)['started_at'], 'and it did not take effect');
    }

    #[Test]
    public function an_action_whose_audit_row_cannot_be_written_does_not_happen(): void
    {
        $task = $this->h->service->createTask($this->chef, $this->command());
        $flaky = new FlakyPort($this->h->central, static fn (string $sql): bool => str_contains($sql, 'INSERT INTO a_elimu_sa_audit_log'));
        $service = $this->h->serviceOver($flaky);

        $e = $this->refusal(fn () => $service->transitionTask($this->chef, $task->id, TaskAction::Start));

        self::assertSame(503, $e->status);
        self::assertNull($this->h->row('a_elimu_sa_tasks', $task->id)['started_at']);
    }

    #[Test]
    public function a_task_whose_phase_cannot_be_written_is_not_kept_without_its_phases(): void
    {
        $flaky = new FlakyPort($this->h->central, static fn (string $sql): bool => str_contains($sql, 'INSERT INTO a_elimu_sa_task_phases'));
        $service = $this->h->serviceOver($flaky);

        try {
            $service->createTask($this->chef, $this->command(phases: [new PhaseInput(0, 'Phase', 'desc')]));
            self::fail('the failing phase write must surface');
        } catch (\RuntimeException $e) {
            self::assertSame('FlakyPort: refused statement', $e->getMessage());
        }

        self::assertSame(0, $this->h->count('a_elimu_sa_tasks'), 'the task is rolled back with the phase that failed');
    }

    #[Test]
    public function a_failed_commit_leaves_no_open_transaction_on_the_central_connection(): void
    {
        // The kernel's commit() decrements its depth before the driver's commit, so a
        // throwing driver commit leaves the PDO transaction open unless the service
        // rolls the driver back itself. This test is that failure, forced.
        $commitFails = new FlakyPort($this->h->central, static fn (): bool => false);
        $commitFails->failCommit = true;
        $service = $this->h->serviceOver($commitFails);

        try {
            $service->createTask($this->chef, $this->command('Jamais écrite'));
            self::fail('a failed commit must surface');
        } catch (\RuntimeException $e) {
            self::assertSame('FlakyPort: commit refused', $e->getMessage());
        }

        self::assertFalse($this->h->central->inTransaction(), 'the central connection was left inside a transaction');
        self::assertSame(0, $this->h->count('a_elimu_sa_tasks'), 'and nothing was kept');
    }

    #[Test]
    public function an_unknown_task_is_404_and_a_refused_transition_is_422(): void
    {
        self::assertSame(404, $this->refusal(fn () => $this->h->service->transitionTask($this->chef, 999, TaskAction::Start))->status);

        $task = $this->h->service->createTask($this->chef, $this->command());
        self::assertSame(422, $this->refusal(fn () => $this->h->service->transitionTask($this->chef, $task->id, TaskAction::Reopen))->status);
    }

    #[Test]
    public function every_action_row_names_the_seat_that_acted(): void
    {
        $this->h->seat(9, 'second@example.test', name: 'Second');
        $second = ConsoleHarness::identityFor(9);

        $task = $this->h->service->createTask($this->chef, $this->command());
        $this->h->service->updateTask($second, $task->id, $this->command('Renommée'));
        $this->h->service->transitionTask($second, $task->id, TaskAction::Start);

        $rows = array_values(array_filter($this->h->audits(), static fn (array $r): bool => str_starts_with($r['action'], 'TASK_')));
        self::assertSame(['operator:1', 'operator:9', 'operator:9'], array_column($rows, 'actor'));
        self::assertSame([1, 9, 9], array_map('intval', array_column($rows, 'admin_id')));
    }

    #[Test]
    public function the_reading_of_the_board_is_not_audited(): void
    {
        $this->h->service->listTasks($this->chef);

        self::assertSame([], $this->h->audits());
    }

    private function refusal(callable $call): ConsoleRefused
    {
        try {
            $call();
        } catch (ConsoleRefused $e) {
            return $e;
        }

        self::fail('expected a ConsoleRefused');
    }
}
