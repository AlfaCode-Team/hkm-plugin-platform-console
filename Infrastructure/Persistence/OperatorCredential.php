<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Persistence;

use Plugins\PlatformConsole\Domain\Shared\Operator;

/**
 * An operator and the hash that proves it. Returned only to the authentication
 * path; `#[\SensitiveParameter]` marks the hash so a stack trace prints it as
 * redacted.
 */
final readonly class OperatorCredential
{
    public function __construct(
        public Operator $operator,
        #[\SensitiveParameter] public string $passwordHash,
    ) {}
}
