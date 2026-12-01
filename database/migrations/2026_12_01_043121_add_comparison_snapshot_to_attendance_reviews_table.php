<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('attendance_reviews', function (Blueprint $table): void {
            $table->json('comparison_snapshot')->nullable();
        });
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('ALTER TABLE [attendance_reviews] ADD CONSTRAINT [attendance_reviews_snapshot_check] CHECK ([comparison_snapshot] IS NULL OR ISJSON([comparison_snapshot]) = 1)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('ALTER TABLE [attendance_reviews] DROP CONSTRAINT [attendance_reviews_snapshot_check]');
        }
        Schema::table('attendance_reviews', function (Blueprint $table): void {
            $table->dropColumn('comparison_snapshot');
        });
    }
};
