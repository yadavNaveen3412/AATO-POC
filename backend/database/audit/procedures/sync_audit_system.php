<?php

return <<<'SQL'
DROP PROCEDURE IF EXISTS sync_audit_system;

CREATE PROCEDURE sync_audit_system()
BEGIN

    /*
     * ------------------------------------------------------------
     * STEP 1
     * Insert newly discovered tables
     * Update metadata for existing tables
     * ------------------------------------------------------------
     */

    INSERT INTO audit_controls
    (
        -- id,
        table_name,
        audit_enabled,
        audit_status,
        audit_table_created,
        triggers_created,
        number_of_columns,
        schema_hash,
        created_at,
        updated_at
    )

    SELECT

        -- UUID(),

        t.TABLE_NAME,

        FALSE,

        'UNREADY',

        FALSE,

        FALSE,

        COUNT(c.COLUMN_NAME),

        get_schema_hash(t.TABLE_NAME),

        NOW(),

        NOW()

    FROM information_schema.TABLES t

    INNER JOIN information_schema.COLUMNS c

        ON c.TABLE_SCHEMA = t.TABLE_SCHEMA
       AND c.TABLE_NAME   = t.TABLE_NAME

    WHERE

        t.TABLE_SCHEMA = DATABASE()

        AND t.TABLE_TYPE = 'BASE TABLE'

        AND t.TABLE_NAME NOT LIKE 'audit_%'

        AND t.TABLE_NAME NOT IN
        (
            'audit_controls',
            'migrations',
            'failed_jobs',
            'password_reset_tokens',
            'personal_access_tokens',
            'cache',
            'cache_locks',
            'jobs',
            'job_batches',
            'sessions'
        )

    GROUP BY
        t.TABLE_NAME

    ON DUPLICATE KEY UPDATE

        number_of_columns = VALUES(number_of_columns),

        schema_hash = VALUES(schema_hash),

        updated_at = NOW();


    /*
     * ------------------------------------------------------------
     * STEP 2
     * Remove deleted business tables
     * ------------------------------------------------------------
     */

    DELETE ac

    FROM audit_controls ac

    LEFT JOIN information_schema.TABLES t

        ON t.TABLE_SCHEMA = DATABASE()
       AND t.TABLE_NAME = ac.table_name

    WHERE
        t.TABLE_NAME IS NULL;

END;
SQL;