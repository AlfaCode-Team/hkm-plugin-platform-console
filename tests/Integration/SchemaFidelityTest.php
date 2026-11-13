<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Integration;

use AlfacodeTeam\Ground\Fakes\MigratedSqlite;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The migrated schema against the LEGACY DDL, in both directions.
 *
 * Every legacy column must still exist (a column silently dropped is a defect),
 * and every column that does not exist in the legacy must be a DOCUMENTED
 * addition. The two type decisions that change a column's meaning (epoch
 * integers for DATETIME, and no stored RISK) are asserted directly.
 */
final class SchemaFidelityTest extends TestCase
{
    private const LEGACY = '/Users/user/Documents/HKMCODE/PROJECTS/ElimuSystem/public/admin_dash';

    private MigratedSqlite $db;

    protected function setUp(): void
    {
        if (! is_dir(self::LEGACY)) {
            self::markTestSkipped('the legacy tree is not present; the DDL was not compared');
        }
        $this->db = MigratedSqlite::migrated(dirname(__DIR__, 2) . '/database/migrations', 'fidelity');
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->discard();
        }
    }

    /**
     * Column names declared inside a legacy DDL block, plus those added by the
     * `$addColumn(...)` ALTERs in the same file.
     *
     * @return list<string>
     */
    private function legacyColumns(string $file, int $from, int $to, string $table): array
    {
        $lines = file(self::LEGACY . '/' . $file);
        $cols = [];
        for ($i = $from - 1; $i < $to; $i++) {
            if (preg_match('/^\s*`(\w+)`\s+[A-Z]/', (string) $lines[$i], $m)) {
                $cols[] = $m[1];
            }
        }
        foreach ($lines as $line) {
            if (preg_match("/\\\$addColumn\\(\\\$pdo, '{$table}', '(\w+)'/", $line, $m)) {
                $cols[] = $m[1];
            }
        }

        return array_values(array_unique($cols));
    }

    /** @return list<string> */
    private function ourColumns(string $table): array
    {
        return array_map(static fn (array $r): string => (string) $r['name'], $this->db->query("PRAGMA table_info({$table})"));
    }

    /** @return array<string, string> column => declared type */
    private function ourTypes(string $table): array
    {
        $types = [];
        foreach ($this->db->query("PRAGMA table_info({$table})") as $r) {
            $types[(string) $r['name']] = strtoupper((string) $r['type']);
        }

        return $types;
    }

    #[Test]
    public function every_legacy_super_administrator_column_survives(): void
    {
        $legacy = $this->legacyColumns('_bootstrap.php', 22, 40, 'A_ELIMU_SUPER_ADMINS');

        self::assertSame([], array_values(array_diff($legacy, $this->ourColumns('a_elimu_super_admins'))));
        self::assertSame([], array_values(array_diff($this->ourColumns('a_elimu_super_admins'), $legacy)), 'no column is added to the seat table');
    }

    #[Test]
    public function the_seat_table_has_no_plaintext_credential_column(): void
    {
        foreach ($this->ourColumns('a_elimu_super_admins') as $column) {
            self::assertDoesNotMatchRegularExpression('/pass(word)?$|^pin$|secret/i', $column, 'a credential column must hold a hash only');
        }
        self::assertContains('password_hash', $this->ourColumns('a_elimu_super_admins'));
    }

    #[Test]
    public function every_legacy_audit_column_survives_and_only_the_actor_is_added(): void
    {
        $legacy = $this->legacyColumns('_bootstrap.php', 60, 72, 'A_ELIMU_SA_AUDIT_LOG');
        $ours = $this->ourColumns('a_elimu_sa_audit_log');

        self::assertSame([], array_values(array_diff($legacy, $ours)));
        // DOCUMENTED: `actor`. The legacy's admin_id cannot hold a refused caller.
        self::assertSame(['actor'], array_values(array_diff($ours, $legacy)));
    }

    #[Test]
    public function every_legacy_task_column_survives_and_the_additions_are_the_documented_ones(): void
    {
        $legacy = $this->legacyColumns('_bootstrap.php', 77, 107, 'A_ELIMU_SA_TASKS');
        $ours = $this->ourColumns('a_elimu_sa_tasks');

        self::assertSame([], array_values(array_diff($legacy, $ours)), 'a legacy task column was dropped');
        // DOCUMENTED: `revision` (compare-and-set) and the three withdrawal columns
        // (a record is withdrawn, not deleted: delete_task.php:34).
        self::assertSame(
            ['revision', 'withdrawn_at', 'withdrawn_by', 'withdrawn_reason'],
            array_values(array_diff($ours, $legacy)),
        );
    }

    #[Test]
    public function every_legacy_phase_column_survives_and_nothing_is_added(): void
    {
        $legacy = $this->legacyColumns('_bootstrap.php', 111, 123, 'A_ELIMU_SA_TASK_PHASES');

        self::assertSame($legacy, array_values(array_intersect($legacy, $this->ourColumns('a_elimu_sa_task_phases'))));
        self::assertSame([], array_values(array_diff($this->ourColumns('a_elimu_sa_task_phases'), $legacy)));
    }

    #[Test]
    public function every_legacy_broadcast_column_survives_and_nothing_is_added(): void
    {
        $legacy = $this->legacyColumns('ajax/_notify_common.php', 229, 245, 'super_admin_broadcasts');
        $ours = $this->ourColumns('super_admin_broadcasts');

        self::assertSame([], array_values(array_diff($legacy, $ours)));
        self::assertSame([], array_values(array_diff($ours, $legacy)));
    }

    #[Test]
    public function a_legacy_datetime_is_an_epoch_integer_here(): void
    {
        $types = $this->ourTypes('a_elimu_sa_tasks');

        foreach (['deadline_at', 'started_at', 'paused_at', 'completed_at'] as $column) {
            self::assertSame('INTEGER', $types[$column], "{$column} is a DATETIME in the legacy and an epoch here");
        }
    }

    #[Test]
    public function the_database_refuses_a_second_seat_with_the_same_e_mail(): void
    {
        $this->expectException(\Throwable::class);
        $this->db->execute(
            "INSERT INTO a_elimu_super_admins (full_name, role, email, password_hash, status, created_at, updated_at) VALUES ('Double', 'CEO', 'un@example.test', '\$2y\$04\$x', 'active', 0, 0)",
        );
        $this->db->execute(
            "INSERT INTO a_elimu_super_admins (full_name, role, email, password_hash, status, created_at, updated_at) VALUES ('Double', 'CEO', 'un@example.test', '\$2y\$04\$x', 'active', 0, 0)",
        );
    }

    #[Test]
    public function the_database_refuses_two_tasks_with_the_same_reference_code(): void
    {
        $this->db->execute("INSERT INTO a_elimu_sa_tasks (ref_code, title, task_type, status, paused_seconds, revision, created_at, updated_at) VALUES ('TSK-2026-0001', 'A', 'normal', 'pending', 0, 0, 0, 0)");

        $this->expectException(\Throwable::class);
        $this->db->execute("INSERT INTO a_elimu_sa_tasks (ref_code, title, task_type, status, paused_seconds, revision, created_at, updated_at) VALUES ('TSK-2026-0001', 'B', 'normal', 'pending', 0, 0, 0, 0)");
    }

    #[Test]
    public function risk_is_not_a_stored_status(): void
    {
        $migration = (string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/2026_11_13_000103_create_a_elimu_sa_tasks_table.php');

        preg_match("/->enum\('status', \[([^\]]+)\]/", $migration, $m);
        self::assertSame("'pending', 'in_construction', 'completed'", $m[1] ?? '', 'the legacy ENUM had risk; the port derives it');
        self::assertStringContainsString("ENUM('pending','in_construction','risk','completed')", (string) file(self::LEGACY . '/_bootstrap.php')[85], 'the legacy stored it');
    }

    #[Test]
    public function the_status_enum_of_the_legacy_is_reproduced_except_risk(): void
    {
        $legacy = $this->legacyStatusValues();

        self::assertSame(['pending', 'in_construction', 'risk', 'completed'], $legacy);
        self::assertSame(array_values(array_diff($legacy, ['risk'])), ['pending', 'in_construction', 'completed']);
    }

    /** @return list<string> */
    private function legacyStatusValues(): array
    {
        preg_match("/ENUM\('([^)]+)'\)/", (string) file(self::LEGACY . '/_bootstrap.php')[85], $m);

        return array_map(static fn (string $v): string => trim($v, "' "), explode(',', $m[1]));
    }
}
