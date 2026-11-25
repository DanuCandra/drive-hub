<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['email']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('nik', 50)->unique()->comment('Nomor Induk Karyawan for login; stored as text to preserve leading zeros');
            $table->string('email')->nullable()->change();
            $table->string('role', 20)->nullable()->comment('driver, user, ga, it; existing accounts remain unassigned');
            $table->boolean('is_active')->default(true);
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
     * Reverse the migrations.
     *
     * NIK-only accounts must have an email before restoring the original required email column.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['email']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['nik']);
            $table->dropColumn(['nik', 'role', 'is_active']);
            $table->string('email')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->unique('email');
        });
    }
};
