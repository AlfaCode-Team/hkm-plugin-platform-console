<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\API\DTO;

/** One phase of a task being saved. `id` 0 means a new phase. */
final readonly class PhaseInput
{
    public function __construct(
        public int $id,
        public string $title,
        public string $description,
    ) {}
}
