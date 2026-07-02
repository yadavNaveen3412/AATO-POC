<?php

namespace App\Services\Audit;

use Illuminate\Support\Facades\DB;

class TriggerGenerator
{
    private function generateJsonObject(
        array $columns,
        string $prefix
    ): string {

        $pairs = [];

        foreach ($columns as $column) {

            $pairs[] = "'{$column['name']}'";

            $pairs[] = "{$prefix}.{$column['name']}";
        }

        return "JSON_OBJECT(" . implode(", ", $pairs) . ")";
    }


    private function triggerExists(string $triggerName): bool
    {
        $result = DB::select("
        SELECT 1
        FROM information_schema.TRIGGERS 
        WHERE TRIGGER_SCHEMA = DATABASE()
          AND TRIGGER_NAME = ?
        LIMIT 1;
        ", [$triggerName]);

        return !empty($result);
    }


    public function createInsertTrigger(
        string $tableName,
        array $columns,
        array $identityColumns
    ): void {
        $auditTable = "audit_{$tableName}";

        $newJsonObject = $this->generateJsonObject($columns, 'NEW');

        $triggerName = "trg_audit_ins_{$tableName}";

        if ($this->triggerExists($triggerName)) {
            return;
        }

        $identityColumnNames = array_map(
            fn($column) => $column['name'],
            $identityColumns
        );

        $auditColumns = array_merge(
            $identityColumnNames,
            [
                'action_type',
                'changed_at',
                'changed_by_user_id',
                'changed_by',
                'old_row_data',
                'new_row_data',
            ]
        );

        $auditValues = array_map(
            fn($column) => "NEW.{$column}",
            $identityColumnNames
        );

        $auditValues = array_merge(
            $auditValues,
            [
                "'INSERT'",
                "CURRENT_TIMESTAMP",
                "COALESCE(@audit_user_id, NULL)",
                "COALESCE(@audit_user, 'SYSTEM')",
                "NULL",
                $newJsonObject,
            ]
        );

        $auditColumnsSql = implode(", ", $auditColumns);
        $auditValuesSql = implode(", ", $auditValues);

        $sql = <<<SQL
            CREATE TRIGGER {$triggerName}
            AFTER INSERT ON {$tableName}
            FOR EACH ROW
            BEGIN

                IF EXISTS (
                    SELECT 1
                    FROM audit_controls
                    WHERE table_name = '{$tableName}'
                    AND is_audited = TRUE
                ) THEN

                    INSERT INTO {$auditTable}
                    ({$auditColumnsSql})
                    VALUES
                    ({$auditValuesSql});

                END IF;

            END;
            SQL;

        DB::statement($sql);
    }


    public function createUpdateTrigger(
        string $tableName,
        array $columns,
        array $identityColumns
    ): void {
        $auditTable = "audit_{$tableName}";

        $newJsonObject = $this->generateJsonObject($columns, 'NEW');
        $oldJsonObject = $this->generateJsonObject($columns, 'OLD');

        $triggerName = "trg_audit_upd_{$tableName}";

        if ($this->triggerExists($triggerName)) {
            return;
        }

        $identityColumnNames = array_map(
            fn($column) => $column['name'],
            $identityColumns
        );

        $auditColumns = array_merge(
            $identityColumnNames,
            [
                'action_type',
                'changed_at',
                'changed_by_user_id',
                'changed_by',
                'old_row_data',
                'new_row_data',
            ]
        );

        $auditValues = array_map(
            fn($column) => "NEW.{$column}",
            $identityColumnNames
        );

        $auditValues = array_merge(
            $auditValues,
            [
                "'UPDATE'",
                "CURRENT_TIMESTAMP",
                "COALESCE(@audit_user_id, NULL)",
                "COALESCE(@audit_user, 'SYSTEM')",
                $oldJsonObject,
                $newJsonObject,
            ]
        );

        $auditColumnsSql = implode(", ", $auditColumns);
        $auditValuesSql = implode(", ", $auditValues);

        $sql = <<<SQL
            CREATE TRIGGER {$triggerName}
            AFTER UPDATE ON {$tableName}
            FOR EACH ROW
            BEGIN

                IF EXISTS (
                    SELECT 1
                    FROM audit_controls
                    WHERE table_name = '{$tableName}'
                    AND is_audited = TRUE
                ) THEN

                    INSERT INTO {$auditTable}
                    ({$auditColumnsSql})
                    VALUES
                    ({$auditValuesSql});

                END IF;

            END;
            SQL;

        DB::statement($sql);
    }


    public function createDeleteTrigger(
        string $tableName,
        array $columns,
        array $identityColumns
    ): void {
        $auditTable = "audit_{$tableName}";

        $oldJsonObject = $this->generateJsonObject($columns, 'OLD');

        $triggerName = "trg_audit_del_{$tableName}";

        if ($this->triggerExists($triggerName)) {
            return;
        }

        $identityColumnNames = array_map(
            fn($column) => $column['name'],
            $identityColumns
        );

        $auditColumns = array_merge(
            $identityColumnNames,
            [
                'action_type',
                'changed_at',
                'changed_by_user_id',
                'changed_by',
                'old_row_data',
                'new_row_data',
            ]
        );

        $auditValues = array_map(
            fn($column) => "OLD.{$column}",
            $identityColumnNames
        );

        $auditValues = array_merge(
            $auditValues,
            [
                "'DELETE'",
                "CURRENT_TIMESTAMP",
                "COALESCE(@audit_user_id, NULL)",
                "COALESCE(@audit_user, 'SYSTEM')",
                $oldJsonObject,
                "NULL",
            ]
        );

        $auditColumnsSql = implode(", ", $auditColumns);
        $auditValuesSql = implode(", ", $auditValues);

        $sql = <<<SQL
            CREATE TRIGGER {$triggerName}
            AFTER DELETE ON {$tableName}
            FOR EACH ROW
            BEGIN

                IF EXISTS (
                    SELECT 1
                    FROM audit_controls
                    WHERE table_name = '{$tableName}'
                    AND is_audited = TRUE
                ) THEN

                    INSERT INTO {$auditTable}
                    ({$auditColumnsSql})
                    VALUES
                    ({$auditValuesSql});

                END IF;

            END;
            SQL;

        DB::statement($sql);
    }


    public function sync(
        string $tableName,
        array $columns,
        array $identityColumns
    ): void {

        $this->createInsertTrigger(
            $tableName,
            $columns,
            $identityColumns
        );

        $this->createUpdateTrigger(
            $tableName,
            $columns,
            $identityColumns
        );

        $this->createDeleteTrigger(
            $tableName,
            $columns,
            $identityColumns
        );
    }
}