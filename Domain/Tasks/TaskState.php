<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Tasks;

/**
 * Every timestamp a transition reads, as plain epoch seconds. Immutable: a
 * transition returns a NEW state, so the caller persists exactly what the rule
 * decided and nothing the rule did not.
 */
final readonly class TaskState
{
    public function __construct(
        public TaskType $type,
        public ?int $deadlineAt,
        public ?int $startedAt,
        public ?int $pausedAt,
        public int $pausedSeconds,
        public ?int $completedAt,
        public ?string $completionReport,
    ) {}

    /**
     * The board status at instant $now. Completed wins; an emergency past its
     * deadline is RISK; otherwise pending until work has started.
     *
     * `deadline < now` is strict, as the legacy `deadline_at < NOW()` is
     * (`public/admin_dash/ajax/_tasks_common.php:101`): at the deadline instant the task is not yet late.
     */
    public function statusAt(int $now): TaskStatus
    {
        if ($this->completedAt !== null) {
            return TaskStatus::Completed;
        }
        if ($this->type === TaskType::Emergency && $this->deadlineAt !== null && $this->deadlineAt < $now) {
            return TaskStatus::Risk;
        }

        return $this->startedAt === null ? TaskStatus::Pending : TaskStatus::InConstruction;
    }

    /**
     * The status to STORE. Never `risk`: that is derived at read time. Stored as
     * `completed`, `in_construction` or `pending`, matching what the legacy column
     * holds after its own sweep (`public/admin_dash/ajax/_tasks_common.php:107`).
     */
    public function storedStatus(): TaskStatus
    {
        if ($this->completedAt !== null) {
            return TaskStatus::Completed;
        }

        return $this->startedAt === null ? TaskStatus::Pending : TaskStatus::InConstruction;
    }
}
