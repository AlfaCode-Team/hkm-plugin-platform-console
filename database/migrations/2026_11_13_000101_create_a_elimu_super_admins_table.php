<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * The super-administrator seats. Legacy: `A_ELIMU_SUPER_ADMINS`, created by
 * `public/admin_dash/_bootstrap.php:22-40`.
 *
 * CENTRAL ONLY. A super administrator sits above every school, so the seat
 * list cannot live in one school's database.
 *
 * `password_hash` is the ONLY credential column. The legacy column is the same
 * (`public/admin_dash/_bootstrap.php:27`), and it is never a plaintext password. Verification is
 * `HashingPort::check()` in {@see \Plugins\PlatformConsole\Application\Services\ConsoleService}.
 *
 * `email` is unique and stored lower-cased by the writer, so the lookup is an
 * exact match on the same spelling and does not depend on the database's
 * collation (the legacy relied on MySQL's case-insensitive collation).
 */
return new class implements MigrationInterface
{
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('a_elimu_super_admins', function ($table): void {
            $table->id();
            $table->string('full_name', 200);
            $table->string('role', 100);
            $table->string('email', 255);
            $table->string('password_hash', 255);
            $table->date('born')->nullable();
            $table->enum('status', ['active', 'inactive', 'suspended'])->default('active');
            $table->integer('last_login')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent();
            $table->unique(['email'], 'uq_super_admin_email');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('a_elimu_super_admins');
    }
};
