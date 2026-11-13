<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\API\DTO;

use Plugins\PlatformConsole\Domain\Tasks\TaskType;

/**
 * A task as the super administrator typed it. Validated by the service, not
 * here: a command is data, and the rule belongs to the domain.
 *
 * @param list<PhaseInput> $phases
 */
final readonly class CreateTaskCommand
{
    public function __construct(
        public string $title,
        public string $description,
        public TaskType $type,
        public ?int $deadlineAt,
        public array $phases = [],
    ) {}
}
