<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('smtp_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('host', 253)->nullable();
            $table->unsignedInteger('port')->default(587);
            $table->enum('encryption', ['starttls', 'tls', 'none'])->default('starttls');
            $table->string('username', 254)->nullable();
            $table->text('encrypted_password')->nullable();
            $table->string('from_address', 254)->nullable();
            $table->string('from_name', 150)->default('AST DriveHub');
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->dateTime('updated_at', 6)->nullable();
        });

        Schema::create('report_recipients', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150)->nullable();
            $table->string('email', 254)->unique();
            $table->timestamps(6);
        });

        Schema::create('report_schedules', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->enum('frequency', ['daily', 'monthly']);
            $table->time('send_time');
            $table->unsignedTinyInteger('day_of_month')->nullable();
            $table->date('period_from_month')->nullable();
            $table->date('period_to_month')->nullable();
            $table->date('send_on_date')->nullable();
            $table->unsignedBigInteger('send_time_version')->default(0);
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->boolean('is_enabled')->default(false);
            $table->dateTime('last_dispatched_at', 6)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamps(6);
        });

        Schema::create('report_schedule_recipients', function (Blueprint $table): void {
            $table->foreignId('report_schedule_id')->constrained('report_schedules')->noActionOnDelete();
            $table->foreignId('report_recipient_id')->constrained('report_recipients')->noActionOnDelete();
            $table->primary(['report_schedule_id', 'report_recipient_id'], 'report_schedule_recipient_primary');
            $table->index('report_recipient_id');
        });

        $connection = Schema::getConnection();
        if ($connection->getDriverName() === 'sqlsrv') {
            $connection->statement(<<<'SQL'
                ALTER TABLE [report_schedules] ADD CONSTRAINT [report_schedules_timing_check] CHECK (
                    ([frequency] = 'daily' AND [day_of_month] IS NULL AND [period_from_month] IS NULL
                        AND [period_to_month] IS NULL AND [send_on_date] IS NULL)
                    OR ([frequency] = 'monthly' AND [day_of_month] IS NOT NULL AND [day_of_month] BETWEEN 1 AND 31
                        AND (([period_from_month] IS NULL AND [period_to_month] IS NULL AND [send_on_date] IS NULL)
                          OR ([period_from_month] IS NOT NULL AND [period_to_month] IS NOT NULL AND [send_on_date] IS NOT NULL
                            AND DAY([period_from_month]) = 1 AND DAY([period_to_month]) = 1
                            AND [period_from_month] <= [period_to_month] AND [send_on_date] > EOMONTH([period_to_month]))))
                )
                SQL);
        }

        $connection->table('smtp_settings')->insert(['revision' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('report_schedule_recipients');
        Schema::dropIfExists('report_schedules');
        Schema::dropIfExists('report_recipients');
        Schema::dropIfExists('smtp_settings');
    }
};
