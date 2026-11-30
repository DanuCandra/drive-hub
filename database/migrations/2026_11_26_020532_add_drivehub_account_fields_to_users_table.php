<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['email']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('nik', 50)->unique()->comment('Login identifier; text preserves leading zeros');
            $table->string('email')->nullable()->change();
            $table->string('role', 20)->nullable()->comment('driver, user, ga, it; an unassigned account cannot log in');
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(false);
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'CREATE UNIQUE INDEX [users_email_unique] ON [users] ([email]) WHERE [email] IS NOT NULL'
            );
        } else {
            Schema::table('users', function (Blueprint $table): void {
                $table->unique('email');
            });
        }
    }

    /**
     * NIK-only accounts require an email before restoring Laravel's required email column.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['email']);
            $table->dropUnique(['nik']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['nik', 'role', 'is_active', 'must_change_password']);
            $table->string('email')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->unique('email');
        });
    }
};
