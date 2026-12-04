<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('driver_id')->constrained('drivers')->noActionOnDelete();
            $table->date('service_date')->comment('Local date of the original Clock In in Asia/Jakarta');
            $table->dateTime('recognized_start_at', 6);
            $table->dateTime('recognized_end_at', 6)->nullable();
            $table->unsignedInteger('recognized_duration_minutes')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps(6);
            $table->index(['service_date', 'driver_id']);
            $table->index(['driver_id', 'service_date']);
        });

        $connection = Schema::getConnection();
        $connection->statement(
            'CREATE UNIQUE INDEX work_sessions_one_active_per_driver ON work_sessions (driver_id) WHERE recognized_end_at IS NULL'
        );

        if ($connection->getDriverName() === 'sqlsrv') {
            $connection->statement(<<<'SQL'
                ALTER TABLE [work_sessions] ADD CONSTRAINT [work_sessions_recognized_time_check] CHECK (
                    ([recognized_end_at] IS NULL AND [recognized_duration_minutes] IS NULL)
                    OR ([recognized_end_at] >= [recognized_start_at] AND [recognized_end_at] IS NOT NULL
                        AND [recognized_duration_minutes] IS NOT NULL
                        AND [recognized_duration_minutes] = DATEDIFF_BIG(MICROSECOND, [recognized_start_at], [recognized_end_at]) / 60000000)
                )
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('work_sessions');
    }
};
