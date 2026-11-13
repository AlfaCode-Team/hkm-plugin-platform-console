<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Tasks;

/** `A_ELIMU_SA_TASKS.task_type` (`public/admin_dash/_bootstrap.php:84`). */
enum TaskType: string
{
    case Normal = 'normal';
    case Emergency = 'emergency';
}
