<?php

namespace App\Services\Audit;

use Illuminate\Support\Facades\DB;
use App\Models\AuditControl;

class AuditSyncService
{
    /**
     * Tables that should never be audited.
     */
    private array $excludedTables = [
        'audit_control',
        'cache',
        'cache_locks',
        'failed_jobs',
        'job_batches',
        'jobs',
        'migrations',
        'password_reset_tokens',
        'personal_access_tokens',
        'sessions'
    ];


    public function __construct(
        private ColumnReader $columnReader,
        private AuditTableGenerator $auditTableGenerator,
        private TriggerGenerator $triggerGenerator,
    ) {
    }

    /**
     * Returns all business tables.
     */
    public function getBusinessTables(): array
    {
        $tables = DB::select("
            SELECT table_name
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_type = 'BASE TABLE'
            ORDER BY table_name
        ");

        $businessTables = [];

        foreach ($tables as $table) {
            $tableName = $table->table_name;

            // Ignore audit tables
            if (str_starts_with($tableName, 'audit_')) {
                continue;
            }

            // Ignore excluded tables
            if (in_array($tableName, $this->excludedTables)) {
                continue;
            }

            $businessTables[] = $tableName;
        }

        return $businessTables;
    }

    public function syncAuditControl(array $businessTables): void
    {
        foreach ($businessTables as $tablename) {
            AuditControl::firstOrCreate(
                ['table_name' => $tablename],
                ['is_audited' => true]
            );
        }
    }

    public function syncAuditTables(array $businessTables): void
    {
        foreach ($businessTables as $tableName) {
            $columns = $this->columnReader->getColumns($tableName);

            $identityColumns = $this->columnReader->getIdentityColumns($tableName);

            $this->auditTableGenerator->createAuditTable($tableName, $identityColumns);

            $this->triggerGenerator->sync($tableName, $columns, $identityColumns);
        }
    }

    public function sync(): void
    {
        $businessTables = $this->getBusinessTables();

        $this->syncAuditControl($businessTables);

        $this->syncAuditTables($businessTables);
    }
}