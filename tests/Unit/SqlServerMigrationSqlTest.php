<?php

namespace Tests\Unit;

use Illuminate\Container\Container;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\SqlServerConnection;
use Illuminate\Support\Facades\Schema;
use PDO;
use PHPUnit\Framework\TestCase;

class SqlServerMigrationSqlTest extends TestCase
{
    public function test_attendance_foreign_keys_prevent_cascading_history_deletion(): void
    {
        $statements = array_map($this->normalizeSql(...), $this->compileMigrations());
        $foreignKeys = array_filter($statements, fn (string $statement): bool => str_contains($statement, 'foreign key'));

        $this->assertNotEmpty($foreignKeys);

        foreach ($foreignKeys as $foreignKey) {
            $this->assertStringContainsString('on delete no action', $foreignKey);
        }
    }

    public function test_nik_is_required_and_unique_while_missing_emails_are_excluded_from_uniqueness(): void
    {
        $sql = $this->normalizeSql(implode("\n", $this->compileMigrations()));

        $this->assertStringContainsString('nik nvarchar(50) not null', $sql);
        $this->assertStringContainsString('create unique index users_nik_unique on users (nik)', $sql);
        $this->assertStringContainsString('create unique index users_email_unique on users (email) where email is not null', $sql);
    }

    public function test_attendance_storage_preserves_full_timestamps_nonnegative_values_and_valid_json(): void
    {
        $sql = $this->normalizeSql(implode("\n", $this->compileMigrations()));

        $this->assertStringContainsString('calculated_start_at datetime2(6) null', $sql);
        $this->assertStringContainsString('calculated_end_at datetime2(6) null', $sql);
        $this->assertStringContainsString('confirmed_at datetime2(6) not null', $sql);
        $this->assertStringContainsString('standard_outbound_minutes int null', $sql);
        $this->assertStringContainsString('standard_return_minutes int null', $sql);

        foreach (['radius_meters', 'outbound_minutes', 'return_minutes', 'calculated_duration_minutes', 'recognized_duration_minutes', 'standard_outbound_minutes', 'standard_return_minutes', 'before_duration_minutes', 'after_duration_minutes'] as $column) {
            $this->assertStringContainsString($column.' >= 0', $sql);
        }

        foreach (['selection_snapshot', 'evidence', 'before_values', 'after_values'] as $column) {
            $this->assertStringContainsString($column.' is null or isjson('.$column.') = 1', $sql);
        }
    }

    public function test_rollback_drops_the_filtered_email_index_before_restoring_the_original_column(): void
    {
        $sql = $this->normalizeSql(implode("\n", $this->compileMigrations('down')));
        $dropIndex = strpos($sql, 'drop index users_email_unique on users');
        $restoreColumn = strpos($sql, 'alter table users alter column email nvarchar(255) not null');
        $restoreUnique = strpos($sql, 'create unique index users_email_unique on users (email)');

        $this->assertNotFalse($dropIndex);
        $this->assertNotFalse($restoreColumn);
        $this->assertNotFalse($restoreUnique);
        $this->assertGreaterThan($dropIndex, $restoreColumn);
        $this->assertGreaterThan($restoreColumn, $restoreUnique);
    }

    public function test_sync_storage_preserves_device_time_and_nullable_unique_confirmation_links(): void
    {
        $sql = $this->normalizeSql(implode("\n", $this->compileMigrations()));

        $this->assertStringContainsString('client_recorded_at datetime2(6) not null', $sql);
        $this->assertStringContainsString('received_at datetime2(6) not null', $sql);
        $this->assertStringContainsString('create unique index sync_events_client_event_id_unique', $sql);
        $this->assertStringContainsString('create unique index service_confirmations_sync_event_unique on service_confirmations (sync_event_id) where sync_event_id is not null', $sql);
        $this->assertStringContainsString('base_version is null or base_version >= 0', $sql);
        $this->assertStringContainsString('alter table work_sessions alter column created_at datetime2(6) null', $sql);
        $this->assertStringContainsString('alter table drivers alter column updated_at datetime2(6) null', $sql);
    }

    /**
     * Compile the real migration definitions without opening any database connection.
     *
     * @return list<string>
     */
    private function compileMigrations(string $direction = 'up'): array
    {
        $originalContainer = Container::getInstance();
        $originalSchema = Schema::getFacadeRoot();
        Container::setInstance(new Container);

        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->never())->method('prepare');
        $pdo->expects($this->never())->method('exec');
        $pdo->method('quote')->willReturnCallback(static fn (string $value): string => "'".str_replace("'", "''", $value)."'");
        $connection = new SqlServerConnection(
            $pdo,
            'compile_only',
            '',
            ['driver' => 'sqlsrv'],
        );

        Schema::swap($connection->getSchemaBuilder());

        try {
            $files = glob(dirname(__DIR__, 2).'/database/migrations/*.php');
            sort($files);

            if ($direction === 'down') {
                $files = array_reverse($files);
            }

            $queries = $connection->pretend(function () use ($files, $direction): void {
                foreach ($files as $file) {
                    /** @var Migration $migration */
                    $migration = require $file;
                    $migration->{$direction}();
                }
            });

            return array_map(
                static fn (array $query): string => $query['query'],
                $queries,
            );
        } finally {
            if ($originalSchema === null) {
                Schema::clearResolvedInstance('db.schema');
            } else {
                Schema::swap($originalSchema);
            }

            Container::setInstance($originalContainer);
        }
    }

    private function normalizeSql(string $sql): string
    {
        return strtolower(str_replace(['[', ']', '"'], '', $sql));
    }
}
