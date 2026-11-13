<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Tasks;

/**
 * What a task LOOKS LIKE on the board. Derived, never stored as `risk`:
 * the legacy wrote `status = 'risk'` from a sweep that ran on every read
 * (`public/admin_dash/ajax/_tasks_common.php:94-113`). Here it is a function of the timestamps, so a
 * read writes nothing and a moved deadline clears it at once.
 */
enum TaskStatus: string
{
    case Pending = 'pending';
    case InConstruction = 'in_construction';
    case Risk = 'risk';
    case Completed = 'completed';
}
