<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * The log of announcements a super administrator sent. Legacy:
 * `super_admin_broadcasts`, created at REQUEST time by
 * `public/admin_dash/ajax/_notify_common.php:229-245`, written by
 * `public/admin_dash/ajax/notify_send.php:45` and settled at `public/admin_dash/ajax/notify_send.php:70`.
 *
 * CENTRAL ONLY, and this is verified rather than assumed: the row has no
 * `school_id`, and its only writer takes the sender from the super-administrator
 * session. school-notifications PORT.md §2 declined to own it for that reason and
 * named a platform console as the owner it would need.
 *
 * The fan-out to parents is NOT recorded here. It writes tenant rows through
 * school.notifications; this table records that it happened, and how many devices
 * it reached.
 *
 * Changed: `sent_by_id` is an unsigned integer (the seat id), not the legacy
 * VARCHAR(64) that held the same value from the session as a string.
 */
return new class implements MigrationInterface
{
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('super_admin_broadcasts', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('sent_by_id');
            $table->string('sent_by_name', 255)->default('');
            $table->string('title', 255);
            $table->text('body');
            $table->string('audience_kind', 16)->default('');
            $table->string('audience_label', 255)->default('');
            $table->mediumText('audience_json')->nullable();
            $table->integer('parents')->default(0);
            $table->integer('devices')->default(0);
            $table->integer('pushed')->default(0);
            $table->integer('failed')->default(0);
            $table->integer('created_at');
            $table->index(['created_at'], 'idx_sa_broadcast_created');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('super_admin_broadcasts');
    }
};
