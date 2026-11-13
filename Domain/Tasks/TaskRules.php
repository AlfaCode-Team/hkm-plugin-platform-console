<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Tasks;

/**
 * The workflow of a task, as pure functions over {@see TaskState}.
 *
 * Every refusal here is a decision a reviewer reads, so the order of the checks
 * is the legacy's order (`public/admin_dash/ajax/update_task_status.php:68-160`), and each refusal says
 * why in the words the legacy used.
 */
final class TaskRules
{
    /** `public/admin_dash/ajax/update_task_status.php:44`. A task is "done" only once the work is written up. */
    public const REPORT_MIN = 20;

    /** `public/admin_dash/ajax/save_task.php:50`, `public/admin_dash/ajax/save_task.php:51`: the declared column widths. */
    public const TITLE_MAX = 255;

    public const DESCRIPTION_MAX = 65535;

    /**
     * Apply one transition. Returns the NEW state; throws {@see TransitionRefused}
     * when the rule forbids it. Never mutates, never reads a clock but the one
     * passed in.
     */
    public static function transition(TaskState $s, TaskAction $action, ?string $report, int $now): TaskState
    {
        return match ($action) {
            TaskAction::Start => self::start($s, $now),
            TaskAction::Pause => self::pause($s, $now),
            TaskAction::Resume => self::resume($s, $now),
            TaskAction::Complete => self::complete($s, $report, $now),
            TaskAction::Reopen => self::reopen($s),
        };
    }

    private static function start(TaskState $s, int $now): TaskState
    {
        if ($s->completedAt !== null) {
            throw new TransitionRefused('Cette tâche est déjà terminée.');
        }
        if ($s->startedAt !== null) {
            throw new TransitionRefused('Le travail sur cette tâche a déjà commencé.');
        }

        return new TaskState($s->type, $s->deadlineAt, $now, $s->pausedAt, $s->pausedSeconds, $s->completedAt, $s->completionReport);
    }

    private static function pause(TaskState $s, int $now): TaskState
    {
        if ($s->completedAt !== null) {
            throw new TransitionRefused('Cette tâche est déjà terminée.');
        }
        if ($s->startedAt === null) {
            throw new TransitionRefused('Commencez le travail avant de le mettre en pause.');
        }
        if ($s->pausedAt !== null) {
            throw new TransitionRefused('Cette tâche est déjà en pause.');
        }

        return new TaskState($s->type, $s->deadlineAt, $s->startedAt, $now, $s->pausedSeconds, $s->completedAt, $s->completionReport);
    }

    private static function resume(TaskState $s, int $now): TaskState
    {
        if ($s->completedAt !== null) {
            throw new TransitionRefused('Cette tâche est déjà terminée.');
        }
        if ($s->pausedAt === null) {
            throw new TransitionRefused('Cette tâche n\'est pas en pause.');
        }

        // The pause is banked, so it never counts as working time.
        $banked = $s->pausedSeconds + max(0, $now - $s->pausedAt);

        return new TaskState($s->type, $s->deadlineAt, $s->startedAt, null, $banked, $s->completedAt, $s->completionReport);
    }

    private static function complete(TaskState $s, ?string $report, int $now): TaskState
    {
        if ($s->completedAt !== null) {
            throw new TransitionRefused('Cette tâche est déjà terminée.');
        }
        $text = trim((string) $report);
        if ($text === '') {
            throw new TransitionRefused('Décrivez le travail effectué avant de clôturer cette tâche.');
        }
        if (mb_strlen($text) < self::REPORT_MIN) {
            throw new TransitionRefused('Le rapport de fin est trop bref : décrivez le travail en détail.');
        }
        if (mb_strlen($text) > self::DESCRIPTION_MAX) {
            throw new TransitionRefused('Le rapport de fin dépasse la longueur maximale.');
        }

        // An open pause is banked, and a task closed without ever being started
        // is started at the moment it is closed (COALESCE, public/admin_dash/ajax/update_task_status.php:131).
        $banked = $s->pausedSeconds + ($s->pausedAt !== null ? max(0, $now - $s->pausedAt) : 0);

        return new TaskState($s->type, $s->deadlineAt, $s->startedAt ?? $now, null, $banked, $now, $text);
    }

    private static function reopen(TaskState $s): TaskState
    {
        if ($s->completedAt === null) {
            throw new TransitionRefused('Seule une tâche terminée peut être rouverte.');
        }

        // The report and the start are kept: reopening must not lose the record.
        return new TaskState($s->type, $s->deadlineAt, $s->startedAt, $s->pausedAt, $s->pausedSeconds, null, $s->completionReport);
    }

    /**
     * The reference code shown to people: `TSK-YYYY-NNNN`, derived from the id
     * (`public/admin_dash/ajax/save_task.php:121`), so it is unique without a second sequence.
     */
    public static function refCode(int $year, int $id): string
    {
        return sprintf('TSK-%d-%04d', $year, $id);
    }

    /**
     * The board's sort key, as the legacy `ORDER BY` of `public/admin_dash/ajax/get_tasks.php:29-34`:
     * finished last, then risk, then emergency, then the nearest deadline (none
     * last), then the newest. Smaller sorts first.
     *
     * @return array{0:int,1:int,2:int,3:int}
     */
    public static function boardRank(TaskStatus $status, TaskType $type, ?int $deadlineAt, int $createdAt): array
    {
        return [
            $status === TaskStatus::Completed ? 1 : 0,
            $type === TaskType::Emergency ? 0 : 1,
            $deadlineAt ?? PHP_INT_MAX,
            -$createdAt,
        ];
    }
}
