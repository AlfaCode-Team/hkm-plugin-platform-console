<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Tasks;

/** The five workflow transitions of `update_task_status.php` (its header, lines 13-27). */
enum TaskAction: string
{
    case Start = 'start';
    case Pause = 'pause';
    case Resume = 'resume';
    case Complete = 'complete';
    case Reopen = 'reopen';
}
