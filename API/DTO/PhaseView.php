<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\API\DTO;

final readonly class PhaseView
{
    public function __construct(
        public int $id,
        public int $taskId,
        public string $title,
        public string $description,
        public string $status,
        public int $position,
        public ?int $completedAt,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'task_id' => $this->taskId,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status,
            'position' => $this->position,
            'completed_ts' => $this->completedAt,
        ];
    }
}
