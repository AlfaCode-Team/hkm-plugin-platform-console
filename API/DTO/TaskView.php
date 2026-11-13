<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\API\DTO;

final readonly class TaskView
{
    /** @param list<PhaseView> $phases */
    public function __construct(
        public int $id,
        public string $refCode,
        public string $title,
        public string $description,
        public string $type,
        public string $status,
        public ?int $deadlineAt,
        public ?int $startedAt,
        public ?int $pausedAt,
        public int $pausedSeconds,
        public ?int $completedAt,
        public int $createdAt,
        public ?string $report,
        public ?string $author,
        public array $phases,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'ref_code' => $this->refCode,
            'title' => $this->title,
            'description' => $this->description,
            'task_type' => $this->type,
            'status' => $this->status,
            'deadline_ts' => $this->deadlineAt,
            'started_ts' => $this->startedAt,
            'paused_ts' => $this->pausedAt,
            'paused_seconds' => $this->pausedSeconds,
            'completed_ts' => $this->completedAt,
            'created_ts' => $this->createdAt,
            'report' => $this->report,
            'author' => $this->author,
            'phases' => array_map(static fn (PhaseView $p): array => $p->toArray(), $this->phases),
        ];
    }
}
