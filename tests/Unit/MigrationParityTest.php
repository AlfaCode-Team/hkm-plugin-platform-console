<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every table in this plugin is PLATFORM-WIDE, so every table is created in the
 * CENTRAL database only, from `database/migrations/`. `database/tenant-template/`
 * is empty: a per-school copy of any of these tables would hold rows that belong
 * to no school.
 *
 * Copied from the shape of hkm-plugin-school-library's MigrationParityTest.
 */
final class MigrationParityTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../database';

    /** Platform-wide: the central database only. */
    private const CENTRAL = [
        '2026_11_13_000101_create_a_elimu_super_admins_table.php',
        '2026_11_13_000102_create_a_elimu_sa_audit_log_table.php',
        '2026_11_13_000103_create_a_elimu_sa_tasks_table.php',
        '2026_11_13_000104_create_a_elimu_sa_task_phases_table.php',
        '2026_11_13_000105_create_super_admin_broadcasts_table.php',
    ];

    /** Per-school: none. */
    private const TENANT = [];

    /** @return list<string> */
    private function names(string $dir): array
    {
        return array_map('basename', glob(self::ROOT . '/' . $dir . '/*.php') ?: []);
    }

    #[Test]
    public function the_central_directory_holds_exactly_the_platform_tables(): void
    {
        self::assertSame(self::CENTRAL, $this->names('migrations'));
    }

    #[Test]
    public function the_tenant_template_holds_no_table(): void
    {
        self::assertSame(self::TENANT, $this->names('tenant-template'));
    }

    #[Test]
    public function no_central_table_is_also_created_in_the_tenant_template(): void
    {
        // Asserted over the CENTRAL list, which is never empty. Iterating the
        // tenant template instead would pass vacuously while it is empty.
        self::assertNotEmpty(self::CENTRAL);
        foreach (self::CENTRAL as $name) {
            self::assertFileDoesNotExist(self::ROOT . '/tenant-template/' . $name);
        }
    }

    #[Test]
    public function every_central_migration_is_in_the_central_numbering_range(): void
    {
        foreach (self::CENTRAL as $name) {
            self::assertMatchesRegularExpression('/^\d{4}_\d{2}_\d{2}_0001\d{2}_/', $name, 'central-only numbering is YYYY_MM_DD_0001NN_*');
        }
    }
}
