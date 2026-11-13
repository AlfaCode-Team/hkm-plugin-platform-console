<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HashingPort;

/**
 * A REAL bcrypt hasher at a suite-friendly cost.
 *
 * Not a ground fake: `FakeHasher` is a deterministic digest, so it cannot tell a
 * correct password check from one that accepts anything. The authentication
 * tests need `password_verify()` to be actually running. The cost is 4 (the
 * minimum PHP accepts) only so the suite is fast; the module never chooses a
 * production cost itself, the project's HashingPort does, and the dummy hash
 * uses that same port, so timing parity holds at whatever cost is deployed.
 */
final class BcryptHasher implements HashingPort
{
    public const SUITE_COST = 4;

    public function make(string $value, array $options = []): string
    {
        return password_hash($value, PASSWORD_BCRYPT, ['cost' => $options['cost'] ?? self::SUITE_COST]);
    }

    public function check(string $value, string $hashedValue): bool
    {
        return password_verify($value, $hashedValue);
    }

    public function needsRehash(string $hashedValue, array $options = []): bool
    {
        return password_needs_rehash($hashedValue, PASSWORD_BCRYPT, ['cost' => $options['cost'] ?? self::SUITE_COST]);
    }
}
