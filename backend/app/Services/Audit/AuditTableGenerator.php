<?php

namespace App\Services\Audit;

use Illuminate\Support\Facades\DB;

class AuditTableGenerator
{
    public function createAuditTable(
        string $tableName,
        array $identityColumns
    ): void {
        $auditTableName = "audit_{$tableName}";

        if ($this->tableExists($auditTableName)) {
            return;
        }

        $sql = $this->generateCreateTableSQL(
            $tableName,
            $identityColumns
        );

        DB::statement($sql);
    }

    public function generateCreateTableSQL(
        string $tableName,
        array $identityColumns
    ): string {
        $sql = [];

        $sql[] = "CREATE TABLE audit_{$tableName} (";
        $sql[] = "    audit_id VARCHAR(36) DEFAULT (UUID()) PRIMARY KEY,";

        foreach ($identityColumns as $column) {
            $nullable = (strtoupper($column['nullable'] ?? '') === "YES") ? "NULL" : "NOT NULL";
            $sql[] = "    {$column['name']} {$column['type']} {$nullable},";
        }

        $sql[] = "    action_type ENUM('INSERT','UPDATE','DELETE') NOT NULL,";
        $sql[] = "    changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,";
        $sql[] = "    changed_by_user_id CHAR(36),";
        $sql[] = "    changed_by VARCHAR(255),";
        $sql[] = "    old_row_data JSON,";
        $sql[] = "    new_row_data JSON";
        $sql[] = ");";

        return implode("\n", $sql);
    }

    private function tableExists(string $tableName): bool
    {
        $result = DB::select("
        SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = ?
        LIMIT 1
        ", [$tableName]);

        return !empty($result);
    }
}