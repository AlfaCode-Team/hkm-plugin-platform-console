<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HashingPort;

/**
 * Counts how many times the hasher is asked to CHECK a value. Used to prove an
 * unknown e-mail costs the same hash work as a wrong password (timing parity).
 */
final class CountingHasher implements HashingPort
{
    public int $checks = 0;

    public function __construct(private readonly HashingPort $inner) {}

    public function make(string $value, array $options = []): string
    {
        return $this->inner->make($value, $options);
    }

    public function check(string $value, string $hashedValue): bool
    {
        $this->checks++;

        return $this->inner->check($value, $hashedValue);
    }

    public function needsRehash(string $hashedValue, array $options = []): bool
    {
        return $this->inner->needsRehash($hashedValue, $options);
    }
}
