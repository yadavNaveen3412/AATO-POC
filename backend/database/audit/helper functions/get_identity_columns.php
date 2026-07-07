<?php

return <<<'SQL'
DROP FUNCTION IF EXISTS get_identity_columns;

CREATE FUNCTION get_identity_columns(
    p_table_name VARCHAR(64)
)
RETURNS TEXT
READS SQL DATA
BEGIN

    DECLARE v_columns TEXT;

    /*
     * ------------------------------------------------------------
     * STEP 1
     * Return PRIMARY KEY column definitions
     * ------------------------------------------------------------
     */

    SELECT
        GROUP_CONCAT(
            CONCAT(
                '`', c.COLUMN_NAME, '` ',
                c.COLUMN_TYPE,
                CASE
                    WHEN c.IS_NULLABLE = 'NO'
                    THEN ' NOT NULL'
                    ELSE ' NULL'
                END
            )
            ORDER BY k.ORDINAL_POSITION
            SEPARATOR ', '
        )
    INTO v_columns
    FROM information_schema.KEY_COLUMN_USAGE k
    INNER JOIN information_schema.COLUMNS c
        ON c.TABLE_SCHEMA = k.TABLE_SCHEMA
       AND c.TABLE_NAME = k.TABLE_NAME
       AND c.COLUMN_NAME = k.COLUMN_NAME
    WHERE k.TABLE_SCHEMA = DATABASE()
      AND k.TABLE_NAME = p_table_name
      AND k.CONSTRAINT_NAME = 'PRIMARY';

    IF v_columns IS NOT NULL THEN
        RETURN v_columns;
    END IF;

    /*
     * ------------------------------------------------------------
     * STEP 2
     * Fall back to first UNIQUE index
     * ------------------------------------------------------------
     */

    SELECT
        GROUP_CONCAT(
            CONCAT(
                '`', c.COLUMN_NAME, '` ',
                c.COLUMN_TYPE,
                CASE
                    WHEN c.IS_NULLABLE = 'NO'
                    THEN ' NOT NULL'
                    ELSE ' NULL'
                END
            )
            ORDER BY s.SEQ_IN_INDEX
            SEPARATOR ', '
        )
    INTO v_columns
    FROM information_schema.STATISTICS s
    INNER JOIN information_schema.COLUMNS c
        ON c.TABLE_SCHEMA = s.TABLE_SCHEMA
       AND c.TABLE_NAME = s.TABLE_NAME
       AND c.COLUMN_NAME = s.COLUMN_NAME
    WHERE s.TABLE_SCHEMA = DATABASE()
      AND s.TABLE_NAME = p_table_name
      AND s.NON_UNIQUE = 0
      AND s.INDEX_NAME <> 'PRIMARY'
      AND s.INDEX_NAME = (
            SELECT MIN(INDEX_NAME)
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = p_table_name
              AND NON_UNIQUE = 0
              AND INDEX_NAME <> 'PRIMARY'
      );

    RETURN v_columns;

END;
SQL;