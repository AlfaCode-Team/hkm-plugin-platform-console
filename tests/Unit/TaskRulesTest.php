<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\Domain\Tasks\TaskAction;
use Plugins\PlatformConsole\Domain\Tasks\TaskRules;
use Plugins\PlatformConsole\Domain\Tasks\TaskState;
use Plugins\PlatformConsole\Domain\Tasks\TaskStatus;
use Plugins\PlatformConsole\Domain\Tasks\TaskType;
use Plugins\PlatformConsole\Domain\Tasks\TransitionRefused;

/**
 * The workflow, as pure functions. Every refusal is asserted with its French
 * message, because the message is the legacy's and a reviewer checks it there.
 */
final class TaskRulesTest extends TestCase
{
    private const NOW = 1_800_000_000;
    private const LONG_REPORT = 'Rédaction complète du compte rendu de travail effectué.';

    private function state(
        TaskType $type = TaskType::Normal,
        ?int $deadline = null,
        ?int $started = null,
        ?int $paused = null,
        int $banked = 0,
        ?int $completed = null,
        ?string $report = null,
    ): TaskState {
        return new TaskState($type, $deadline, $started, $paused, $banked, $completed, $report);
    }

    #[Test]
    public function a_new_task_is_pending(): void
    {
        self::assertSame(TaskStatus::Pending, $this->state()->statusAt(self::NOW));
    }

    #[Test]
    public function work_started_is_in_construction(): void
    {
        self::assertSame(TaskStatus::InConstruction, $this->state(started: self::NOW - 60)->statusAt(self::NOW));
    }

    #[Test]
    public function completed_wins_over_everything(): void
    {
        $s = $this->state(TaskType::Emergency, deadline: self::NOW - 999, started: 1, completed: self::NOW);

        self::assertSame(TaskStatus::Completed, $s->statusAt(self::NOW));
    }

    #[Test]
    public function an_emergency_past_its_deadline_is_risk(): void
    {
        self::assertSame(TaskStatus::Risk, $this->state(TaskType::Emergency, deadline: self::NOW - 1)->statusAt(self::NOW));
    }

    #[Test]
    public function the_deadline_instant_itself_is_not_yet_late(): void
    {
        // Legacy: `deadline_at < NOW()` (public/admin_dash/ajax/_tasks_common.php:101). Strict.
        self::assertNotSame(TaskStatus::Risk, $this->state(TaskType::Emergency, deadline: self::NOW)->statusAt(self::NOW));
    }

    #[Test]
    public function a_normal_task_past_its_deadline_is_never_risk(): void
    {
        self::assertSame(TaskStatus::Pending, $this->state(TaskType::Normal, deadline: self::NOW - 1)->statusAt(self::NOW));
    }

    #[Test]
    public function risk_clears_the_moment_the_deadline_moves_into_the_future(): void
    {
        $late = $this->state(TaskType::Emergency, deadline: self::NOW - 1);
        $moved = $this->state(TaskType::Emergency, deadline: self::NOW + 1);

        self::assertSame(TaskStatus::Risk, $late->statusAt(self::NOW));
        self::assertSame(TaskStatus::Pending, $moved->statusAt(self::NOW));
    }

    #[Test]
    public function the_stored_status_is_never_risk(): void
    {
        $overdue = $this->state(TaskType::Emergency, deadline: self::NOW - 1, started: 5);

        self::assertSame(TaskStatus::InConstruction, $overdue->storedStatus(), 'RISK is derived at read time, never written');
    }

    #[Test]
    public function start_stamps_the_start_and_refuses_a_second_start(): void
    {
        $next = TaskRules::transition($this->state(), TaskAction::Start, null, self::NOW);

        self::assertSame(self::NOW, $next->startedAt);
        $this->expectException(TransitionRefused::class);
        $this->expectExceptionMessage('Le travail sur cette tâche a déjà commencé.');
        TaskRules::transition($next, TaskAction::Start, null, self::NOW + 1);
    }

    #[Test]
    public function a_completed_task_cannot_be_started(): void
    {
        $this->expectException(TransitionRefused::class);
        TaskRules::transition($this->state(completed: 1, report: self::LONG_REPORT), TaskAction::Start, null, self::NOW);
    }

    #[Test]
    public function pause_needs_work_started_and_refuses_a_double_pause(): void
    {
        $this->expectException(TransitionRefused::class);
        $this->expectExceptionMessage('Commencez le travail avant de le mettre en pause.');
        TaskRules::transition($this->state(), TaskAction::Pause, null, self::NOW);
    }

    #[Test]
    public function a_second_pause_is_refused(): void
    {
        $paused = $this->state(started: 1, paused: 5);

        $this->expectException(TransitionRefused::class);
        $this->expectExceptionMessage('Cette tâche est déjà en pause.');
        TaskRules::transition($paused, TaskAction::Pause, null, self::NOW);
    }

    #[Test]
    public function resume_banks_the_pause_so_it_is_not_working_time(): void
    {
        $paused = $this->state(started: 1, paused: self::NOW - 120, banked: 30);

        $next = TaskRules::transition($paused, TaskAction::Resume, null, self::NOW);

        self::assertSame(150, $next->pausedSeconds);
        self::assertNull($next->pausedAt);
    }

    #[Test]
    public function resume_of_an_unpaused_task_is_refused(): void
    {
        $this->expectException(TransitionRefused::class);
        $this->expectExceptionMessage("Cette tâche n'est pas en pause.");
        TaskRules::transition($this->state(started: 1), TaskAction::Resume, null, self::NOW);
    }

    #[Test]
    public function complete_requires_a_report(): void
    {
        $this->expectException(TransitionRefused::class);
        $this->expectExceptionMessage('Décrivez le travail effectué');
        TaskRules::transition($this->state(started: 1), TaskAction::Complete, '   ', self::NOW);
    }

    #[Test]
    public function complete_refuses_a_report_under_twenty_characters(): void
    {
        $this->expectException(TransitionRefused::class);
        $this->expectExceptionMessage('trop bref');
        TaskRules::transition($this->state(started: 1), TaskAction::Complete, str_repeat('a', TaskRules::REPORT_MIN - 1), self::NOW);
    }

    #[Test]
    public function a_report_of_exactly_the_minimum_is_accepted(): void
    {
        $next = TaskRules::transition($this->state(started: 1), TaskAction::Complete, str_repeat('a', TaskRules::REPORT_MIN), self::NOW);

        self::assertSame(self::NOW, $next->completedAt);
    }

    #[Test]
    public function complete_banks_an_open_pause(): void
    {
        $s = $this->state(started: 1, paused: self::NOW - 40, banked: 10);

        $next = TaskRules::transition($s, TaskAction::Complete, self::LONG_REPORT, self::NOW);

        self::assertSame(50, $next->pausedSeconds);
        self::assertNull($next->pausedAt);
    }

    #[Test]
    public function a_task_closed_without_starting_is_started_at_closure(): void
    {
        $next = TaskRules::transition($this->state(), TaskAction::Complete, self::LONG_REPORT, self::NOW);

        self::assertSame(self::NOW, $next->startedAt, 'COALESCE(started_at, NOW()) — public/admin_dash/ajax/update_task_status.php:131');
    }

    #[Test]
    public function reopen_keeps_the_report_and_the_start(): void
    {
        $done = $this->state(started: 7, completed: self::NOW, report: self::LONG_REPORT);

        $next = TaskRules::transition($done, TaskAction::Reopen, null, self::NOW + 1);

        self::assertNull($next->completedAt);
        self::assertSame(7, $next->startedAt);
        self::assertSame(self::LONG_REPORT, $next->completionReport, 'the record is kept');
    }

    #[Test]
    public function only_a_completed_task_can_be_reopened(): void
    {
        $this->expectException(TransitionRefused::class);
        $this->expectExceptionMessage('Seule une tâche terminée peut être rouverte.');
        TaskRules::transition($this->state(started: 1), TaskAction::Reopen, null, self::NOW);
    }

    #[Test]
    public function a_refused_transition_does_not_mutate_the_state(): void
    {
        $s = $this->state(started: 1);

        try {
            TaskRules::transition($s, TaskAction::Start, null, self::NOW);
            self::fail('start on a started task must be refused');
        } catch (TransitionRefused) {
            self::assertSame(1, $s->startedAt);
        }
    }

    #[Test]
    public function the_reference_code_is_derived_from_the_id(): void
    {
        self::assertSame('TSK-2026-0007', TaskRules::refCode(2026, 7));
        self::assertSame('TSK-2026-12345', TaskRules::refCode(2026, 12345));
    }

    #[Test]
    public function the_board_puts_finished_last_then_risk_then_emergency_then_nearest_deadline(): void
    {
        $risk = TaskRules::boardRank(TaskStatus::Risk, TaskType::Emergency, self::NOW - 5, 1);
        $emergency = TaskRules::boardRank(TaskStatus::Pending, TaskType::Emergency, self::NOW + 9, 1);
        $soon = TaskRules::boardRank(TaskStatus::Pending, TaskType::Normal, self::NOW + 1, 1);
        $none = TaskRules::boardRank(TaskStatus::Pending, TaskType::Normal, null, 1);
        $done = TaskRules::boardRank(TaskStatus::Completed, TaskType::Emergency, self::NOW - 5, 1);

        $ranks = [$done, $none, $soon, $emergency, $risk];
        usort($ranks, static fn (array $a, array $b): int => $a <=> $b);

        self::assertSame([$risk, $emergency, $soon, $none, $done], $ranks);
    }

    #[Test]
    #[DataProvider('actions')]
    public function every_action_is_a_known_transition(string $action): void
    {
        self::assertInstanceOf(TaskAction::class, TaskAction::from($action));
    }

    /** @return iterable<string, array{string}> */
    public static function actions(): iterable
    {
        foreach (['start', 'pause', 'resume', 'complete', 'reopen'] as $a) {
            yield $a => [$a];
        }
    }
}
