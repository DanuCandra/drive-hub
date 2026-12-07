<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeEndNullability(true);
    }

    public function down(): void
    {
        if (Schema::getConnection()->table('attendance_revisions')->whereNull('after_end_at')->exists()) {
            throw new RuntimeException('Open-session Clock In revisions cannot be represented by the previous schema.');
        }

        $this->changeEndNullability(false);
    }

    private function changeEndNullability(bool $nullable): void
    {
        $connection = Schema::getConnection();
        $sqlServer = $connection->getDriverName() === 'sqlsrv';
        if ($sqlServer) {
            $connection->statement('ALTER TABLE [attendance_revisions] DROP CONSTRAINT [attendance_revisions_time_and_reason_check]');
        }

        Schema::table('attendance_revisions', function (Blueprint $table) use ($nullable): void {
            $table->dateTime('after_end_at', 6)->nullable($nullable)->change();
        });

        if ($sqlServer) {
            $connection->statement(<<<'SQL'
                ALTER TABLE [attendance_revisions] ADD CONSTRAINT [attendance_revisions_time_and_reason_check] CHECK (
                    [revision_number] >= 1 AND LEN(LTRIM(RTRIM([reason]))) > 0
                    AND ([before_end_at] IS NULL OR [before_end_at] >= [before_start_at])
                    AND ([after_end_at] IS NULL OR [after_end_at] >= [after_start_at])
                    AND ([before_end_at] IS NULL OR [after_end_at] IS NOT NULL)
                )
                SQL);
        }
    }
};
