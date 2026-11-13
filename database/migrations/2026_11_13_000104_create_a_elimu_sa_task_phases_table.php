<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * The phases of a task. Legacy: `A_ELIMU_SA_TASK_PHASES`, created by
 * `public/admin_dash/_bootstrap.php:111-123`.
 *
 * CENTRAL ONLY, with its parent. `task_id` is an opaque reference to
 * `a_elimu_sa_tasks.id` in the same database; no cross-database key exists.
 * The school-calendar PORT.md §1 independently assigns this table to the
 * super-administrator board.
 */
return new class implements MigrationInterface
{
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('a_elimu_sa_task_phases', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('task_id');
            $table->string('title', 255);
            $table->text('description');
            $table->enum('status', ['pending', 'completed'])->default('pending');
            $table->unsignedInteger('position')->default(0);
            $table->integer('completed_at')->nullable();
            $table->integer('created_at');
            $table->index(['task_id'], 'idx_sa_phase_task_id');
            $table->index(['status'], 'idx_sa_phase_status');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('a_elimu_sa_task_phases');
    }
};
