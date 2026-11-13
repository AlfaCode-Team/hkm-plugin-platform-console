<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * The console's audit trail. Legacy: `A_ELIMU_SA_AUDIT_LOG`, created by
 * `public/admin_dash/_bootstrap.php:60-72`.
 *
 * CENTRAL ONLY. Its rows describe platform actions, and a tenant database
 * cannot hold them without becoming a copy that drifts. Note that the
 * `audit_log` of `audit.trail` is a DIFFERENT table in every tenant template;
 * this name is not that one (Tenancy's CentralTableGuard documents the trap).
 *
 * ADDED: `actor` (text). The legacy has only `admin_id`, which cannot hold the
 * identity of a REFUSED caller who is not a seat, and that refusal is exactly
 * the row an investigator needs. Legacy rows have a NULL actor.
 *
 * Written BEFORE the action it describes. A row therefore means "requested and
 * validated", not "succeeded"; see the AuditAction docblock.
 */
return new class implements MigrationInterface
{
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('a_elimu_sa_audit_log', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('actor', 64);
            $table->string('action', 100);
            $table->text('detail')->nullable();
            $table->string('ip', 45)->nullable();
            $table->integer('created_at');
            $table->index(['admin_id'], 'idx_sa_audit_admin_id');
            $table->index(['action'], 'idx_sa_audit_action');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('a_elimu_sa_audit_log');
    }
};
