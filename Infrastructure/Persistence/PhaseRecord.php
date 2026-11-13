<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Persistence;

use Plugins\PlatformConsole\Domain\Tasks\PhaseStatus;

final readonly class PhaseRecord
{
    public function __construct(
        public int $id,
        public int $taskId,
        public string $title,
        public string $description,
        public PhaseStatus $status,
        public int $position,
        public ?int $completedAt,
    ) {}
}
