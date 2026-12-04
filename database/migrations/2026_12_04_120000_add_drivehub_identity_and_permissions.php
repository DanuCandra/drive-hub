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
            $table->string('email')->nullable()->change();
            $table->string('nik', 50)->unique();
            $table->string('role', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(false);
        });

        $connection = Schema::getConnection();
        $connection->statement(
            'CREATE UNIQUE INDEX users_email_unique ON users (email) WHERE email IS NOT NULL'
        );
        if ($connection->getDriverName() === 'sqlsrv') {
            $connection->statement(
                "ALTER TABLE [users] ADD CONSTRAINT [users_drivehub_role_check] CHECK ([role] IS NULL OR [role] IN ('it', 'ga', 'driver', 'user', 'security'))"
            );
        }

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->enum('role', ['ga']);
            $table->string('ability', 100);
            $table->timestamps(6);
            $table->unique(['role', 'ability']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');

        $connection = Schema::getConnection();
        if ($connection->getDriverName() === 'sqlsrv') {
            $connection->statement('ALTER TABLE [users] DROP CONSTRAINT [users_drivehub_role_check]');
        }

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
