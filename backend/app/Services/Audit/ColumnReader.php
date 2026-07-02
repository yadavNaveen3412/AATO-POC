<?php

namespace App\Services\Audit;

use Illuminate\Support\Facades\DB;

class ColumnReader
{
    public function getIdentityColumns(string $tableName): array
    {
        // 1. Try Primary Key
        $primaryKeys = DB::select("
            SELECT COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE CONSTRAINT_NAME = 'PRIMARY'
              AND TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
            ORDER BY ORDINAL_POSITION
        ", [$tableName]);

        if (!empty($primaryKeys)) {
            $columnNames = array_map(
                fn($column) => $column->COLUMN_NAME,
                $primaryKeys
            );

            return $this->getColumnMetadata($tableName, $columnNames);
        }

        // 2. Otherwise use the smallest UNIQUE constraint
        $uniqueConstraints = DB::select("
            SELECT
                tc.CONSTRAINT_NAME,
                kcu.COLUMN_NAME,
                kcu.ORDINAL_POSITION
            FROM information_schema.TABLE_CONSTRAINTS tc
            JOIN information_schema.KEY_COLUMN_USAGE kcu
              ON tc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
             AND tc.TABLE_SCHEMA = kcu.TABLE_SCHEMA
             AND tc.TABLE_NAME = kcu.TABLE_NAME
            WHERE tc.TABLE_SCHEMA = DATABASE()
              AND tc.TABLE_NAME = ?
              AND tc.CONSTRAINT_TYPE = 'UNIQUE'
            ORDER BY tc.CONSTRAINT_NAME, kcu.ORDINAL_POSITION
        ", [$tableName]);

        if (empty($uniqueConstraints)) {
            return [];
        }

        $constraints = [];

        foreach ($uniqueConstraints as $constraint) {
            $constraints[$constraint->CONSTRAINT_NAME][] = $constraint->COLUMN_NAME;
        }

        uasort(
            $constraints,
            fn($a, $b) => count($a) <=> count($b)
        );

        $columnNames = reset($constraints);

        return $this->getColumnMetadata($tableName, $columnNames);
    }

    private function getColumnMetadata(
        string $tableName,
        array $columnNames
    ): array {
        if (empty($columnNames)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($columnNames), '?'));

        $params = array_merge([$tableName], $columnNames);

        $columns = DB::select("
            SELECT
                COLUMN_NAME,
                COLUMN_TYPE,
                IS_NULLABLE
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME IN ($placeholders)
            ORDER BY ORDINAL_POSITION
        ", $params);

        return array_map(function ($column) {
            return [
                'name' => $column->COLUMN_NAME,
                'type' => $column->COLUMN_TYPE,
                'nullable' => $column->IS_NULLABLE,
            ];
        }, $columns);
    }

    public function getColumns(string $tableName): array
    {
        $columns = DB::select("
            SELECT
                COLUMN_NAME,
                COLUMN_TYPE,
                IS_NULLABLE
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
            ORDER BY ORDINAL_POSITION
        ", [$tableName]);

        return array_map(function ($column) {

            return [
                'name' => $column->COLUMN_NAME,
                'type' => $column->COLUMN_TYPE,
                'nullable' => $column->IS_NULLABLE === 'YES',
            ];

        }, $columns);
    }
}