<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Shared;

use Plugins\PlatformConsole\Domain\Operators\OperatorStatus;

/**
 * A super administrator, AS THE SEAT STATES IT RIGHT NOW.
 *
 * Built only by {@see \Plugins\PlatformConsole\Application\Services\ConsoleService}
 * from a row in `a_elimu_super_admins`. Nothing outside this plugin can make one,
 * and a role claimed in a token is never copied into it: the role is the
 * seat's, read on every call (school-access D10 makes the same decision).
 */
final readonly class Operator
{
    public function __construct(
        public int $id,
        public string $name,
        public string $role,
        public string $email,
        public OperatorStatus $status,
    ) {}

    public function admitted(): bool
    {
        return $this->status->admitsConsole();
    }

    /** The audit actor. The id is the row's primary key, never a typed value. */
    public function actor(): string
    {
        return 'operator:' . $this->id;
    }
}
