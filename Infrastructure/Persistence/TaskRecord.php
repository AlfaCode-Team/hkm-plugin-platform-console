<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Persistence;

use Plugins\PlatformConsole\Domain\Tasks\TaskState;

/**
 * A task as stored: its state, the revision it was read at, and its phases.
 * `revision` is what a write must match to land; it never leaves this layer.
 *
 * @param list<PhaseRecord> $phases
 */
final readonly class TaskRecord
{
    public function __construct(
        public int $id,
        public string $refCode,
        public string $title,
        public string $description,
        public TaskState $state,
        public int $createdAt,
        public ?int $createdBy,
        public ?string $author,
        public int $revision,
        public bool $withdrawn,
        public array $phases,
    ) {}
}
