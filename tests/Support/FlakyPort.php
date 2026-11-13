<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;

/**
 * A DatabasePort that refuses chosen statements, for proving that an action is
 * refused when its record cannot be written.
 *
 * It wraps a REAL database and forwards everything it does not refuse, so the
 * failure is a failure of one statement, not a fake of the whole store. The
 * predicate receives the SQL text; a match throws, as a lost connection would.
 */
final class FlakyPort implements DatabasePort
{
    /** @var callable(string):bool */
    private $refuse;

    /** @var (callable(string):void)|null runs BEFORE a statement is forwarded: a concurrent writer, simulated */
    private $before;

    /** How many statements were refused, so a test can prove the refusal happened. */
    public int $refused = 0;

    /** When true, the driver's COMMIT throws, as a lost connection at commit time would. */
    public bool $failCommit = false;

    public function __construct(
        private readonly DatabasePort $inner,
        callable $refuse,
        ?callable $before = null,
    ) {
        $this->refuse = $refuse;
        $this->before = $before;
    }

    public function query(string $sql, array $params = []): array
    {
        return $this->inner->query($sql, $params);
    }

    public function queryOne(string $sql, array $params = []): ?array
    {
        return $this->inner->queryOne($sql, $params);
    }

    public function execute(string $sql, array $params = []): int
    {
        $this->guard($sql);
        if ($this->before !== null) {
            ($this->before)($sql);
        }

        return $this->inner->execute($sql, $params);
    }

    public function upsert(string $table, array $values, array $conflictColumns, ?array $updateColumns = null): int
    {
        return $this->inner->upsert($table, $values, $conflictColumns, $updateColumns);
    }

    public function lastInsertId(?string $sequence = null): string
    {
        return $this->inner->lastInsertId($sequence);
    }

    public function beginTransaction(): void
    {
        $this->inner->beginTransaction();
    }

    public function commit(): void
    {
        if ($this->failCommit) {
            $this->refused++;
            throw new \RuntimeException('FlakyPort: commit refused');
        }
        $this->inner->commit();
    }

    public function rollback(): void
    {
        $this->inner->rollback();
    }

    public function inTransaction(): bool
    {
        return $this->inner->inTransaction();
    }

    private function guard(string $sql): void
    {
        if (($this->refuse)($sql)) {
            $this->refused++;
            throw new \RuntimeException('FlakyPort: refused statement');
        }
    }
}
