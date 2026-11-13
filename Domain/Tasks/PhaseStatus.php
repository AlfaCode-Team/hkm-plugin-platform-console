<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Tasks;

/** `A_ELIMU_SA_TASK_PHASES.status` (`public/admin_dash/_bootstrap.php:116`). */
enum PhaseStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
}
