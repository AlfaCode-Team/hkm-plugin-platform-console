<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Operators;

/**
 * The lifecycle of a super-administrator seat. Values match the legacy
 * `A_ELIMU_SUPER_ADMINS.status` ENUM exactly (`public/admin_dash/_bootstrap.php:29`), so the
 * table is read without translation.
 */
enum OperatorStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Suspended = 'suspended';

    public function admitsConsole(): bool
    {
        return $this === self::Active;
    }
}
