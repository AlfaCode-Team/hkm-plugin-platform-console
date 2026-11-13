<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\API\DTO;

/**
 * What a consumer may see of an operator. The email and the password hash are
 * deliberately absent: nothing that needs to show a name needs the credential.
 */
final readonly class OperatorView
{
    public function __construct(
        public int $id,
        public string $name,
        public string $role,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'role' => $this->role];
    }
}
