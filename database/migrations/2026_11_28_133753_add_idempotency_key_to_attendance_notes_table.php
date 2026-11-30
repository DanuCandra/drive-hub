<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_notes', function (Blueprint $table): void {
            $table->uuid('idempotency_key')->nullable();
        });
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('CREATE UNIQUE INDEX [attendance_notes_idempotency_key_unique] ON [attendance_notes] ([idempotency_key]) WHERE [idempotency_key] IS NOT NULL');
        } else {
            Schema::table('attendance_notes', function (Blueprint $table): void {
                $table->unique('idempotency_key');
            });
        }
    }

    public function down(): void
    {
        Schema::table('attendance_notes', function (Blueprint $table): void {
            $table->dropUnique('attendance_notes_idempotency_key_unique');
            $table->dropColumn('idempotency_key');
        });
    }
};
