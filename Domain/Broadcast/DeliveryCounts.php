<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Broadcast;

/**
 * What the fan-out reported. Counts only: a negative number is a caller bug
 * and is refused rather than stored.
 */
final readonly class DeliveryCounts
{
    private function __construct(
        public int $devices,
        public int $pushed,
        public int $failed,
    ) {}

    public static function of(int $devices, int $pushed, int $failed): self
    {
        if ($devices < 0 || $pushed < 0 || $failed < 0) {
            throw new \DomainException('Un compte de livraison ne peut pas être négatif.');
        }

        return new self($devices, $pushed, $failed);
    }
}
