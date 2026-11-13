<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\API\DTO;

final readonly class AuditView
{
    public function __construct(
        public int $id,
        public string $actor,
        public string $action,
        public string $detail,
        public ?string $ip,
        public int $createdAt,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'actor' => $this->actor,
            'action' => $this->action,
            'detail' => $this->detail,
            'ip' => $this->ip,
            'created_ts' => $this->createdAt,
        ];
    }
}
