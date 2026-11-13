<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\API\DTO;

final readonly class BroadcastView
{
    public function __construct(
        public int $id,
        public string $sentByName,
        public string $title,
        public string $body,
        public string $audienceKind,
        public string $audienceLabel,
        public int $parents,
        public int $devices,
        public int $pushed,
        public int $failed,
        public int $createdAt,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'sent_by_name' => $this->sentByName,
            'title' => $this->title,
            'body' => $this->body,
            'audience_kind' => $this->audienceKind,
            'audience_label' => $this->audienceLabel,
            'parents' => $this->parents,
            'devices' => $this->devices,
            'pushed' => $this->pushed,
            'failed' => $this->failed,
            'created_ts' => $this->createdAt,
        ];
    }
}
