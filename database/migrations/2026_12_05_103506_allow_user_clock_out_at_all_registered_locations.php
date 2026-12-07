<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->updateActorConstraint(allowAstForUser: true);

        Schema::table('passengers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('mess_location_id');
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->table('attendance_events')
            ->where('actor_role', 'user')->where('event_type', 'clock_out')->where('location_type', 'AST')->exists()) {
            throw new RuntimeException('User Clock Out events at AST cannot be represented by the previous schema.');
        }

        $this->updateActorConstraint(allowAstForUser: false);
        Schema::table('passengers', function (Blueprint $table): void {
            $table->foreignId('mess_location_id')->nullable()->constrained('locations')->noActionOnDelete();
        });
    }

    private function updateActorConstraint(bool $allowAstForUser): void
    {
        $connection = Schema::getConnection();
        if ($connection->getDriverName() !== 'sqlsrv') {
            return;
        }

        $userLocationTypes = $allowAstForUser ? "'AST', 'MESS'" : "'MESS'";
        $connection->statement('ALTER TABLE [attendance_events] DROP CONSTRAINT [attendance_events_actor_check]');
        $connection->statement(<<<SQL
            ALTER TABLE [attendance_events] ADD CONSTRAINT [attendance_events_actor_check] CHECK (
                ([event_type] = 'clock_in' AND [actor_role] = 'driver'
                    AND [return_assignment_id] IS NULL AND [location_source] = 'gps')
                OR ([event_type] = 'clock_out' AND [return_assignment_id] IS NOT NULL
                    AND (([actor_role] = 'user' AND [location_type] IN ($userLocationTypes) AND [location_source] = 'gps')
                      OR ([actor_role] = 'security' AND [location_type] = 'AST' AND [location_source] = 'master')))
            )
            SQL);
    }
};
