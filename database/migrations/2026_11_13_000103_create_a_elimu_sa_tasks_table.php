<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * The super administrator's task board. Legacy: `A_ELIMU_SA_TASKS`, created by
 * `public/admin_dash/_bootstrap.php:77-107`, with the columns `paused_at`,
 * `paused_seconds` and `completion_report` added by the ALTERs at `public/admin_dash/_bootstrap.php:146-153`.
 *
 * CENTRAL ONLY. Created by `created_by` a super administrator, with no school
 * anywhere in the row: a platform work item, not a school's.
 *
 * Deliberate differences from the legacy DDL, each one a decision:
 *   - `deadline_at`, `started_at`, `paused_at`, `completed_at` are INTEGER epoch
 *     seconds, not DATETIME. The legacy reads them through UNIX_TIMESTAMP() and
 *     writes through FROM_UNIXTIME() precisely to avoid a timezone question
 *     (`public/admin_dash/ajax/_tasks_common.php:115-121`); storing the epoch removes the question.
 *   - `status` no longer stores `risk`. RISK is derived from the deadline at read
 *     time; the legacy wrote it from a sweep that ran on every request.
 *   - `revision` is new: the compare-and-set that the legacy's read-then-write
 *     workflow (`public/admin_dash/ajax/update_task_status.php:58-82`) did not have.
 *   - `withdrawn_at`, `withdrawn_by`, `withdrawn_reason` are new. The legacy
 *     deleted the row (`public/admin_dash/ajax/delete_task.php:34`); a completion report is a record and
 *     is withdrawn, not destroyed.
 */
return new class implements MigrationInterface
{
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('a_elimu_sa_tasks', function ($table): void {
            $table->id();
            $table->string('ref_code', 32)->nullable();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->enum('task_type', ['normal', 'emergency'])->default('normal');
            $table->enum('status', ['pending', 'in_construction', 'completed'])->default('pending');
            $table->integer('deadline_at')->nullable();
            $table->integer('started_at')->nullable();
            $table->integer('paused_at')->nullable();
            $table->unsignedInteger('paused_seconds')->default(0);
            $table->integer('completed_at')->nullable();
            $table->text('completion_report')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->integer('created_at');
            $table->integer('updated_at');
            $table->unsignedInteger('revision')->default(0);
            $table->integer('withdrawn_at')->nullable();
            $table->unsignedBigInteger('withdrawn_by')->nullable();
            $table->text('withdrawn_reason')->nullable();
            $table->unique(['ref_code'], 'uq_sa_task_ref_code');
            $table->index(['status'], 'idx_sa_task_status');
            $table->index(['task_type'], 'idx_sa_task_type');
            $table->index(['deadline_at'], 'idx_sa_task_deadline');
            $table->index(['created_by'], 'idx_sa_task_created_by');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('a_elimu_sa_tasks');
    }
};
