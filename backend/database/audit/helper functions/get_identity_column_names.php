<?php

return <<<'SQL'
DROP FUNCTION IF EXISTS get_identity_column_names;

CREATE FUNCTION get_identity_column_names(
    p_table_name VARCHAR(64),
    p_alias VARCHAR(10)
)
RETURNS TEXT
READS SQL DATA
BEGIN

    DECLARE v_columns TEXT;

    /*
     * ------------------------------------------------------------
     * STEP 1
     * PRIMARY KEY
     * ------------------------------------------------------------
     */

    SELECT
        GROUP_CONCAT(
            CONCAT(
                CASE
                    WHEN p_alias IS NULL OR p_alias = ''
                    THEN ''
                    ELSE CONCAT(p_alias, '.')
                END,
                '`',
                k.COLUMN_NAME,
                '`'
            )
            ORDER BY k.ORDINAL_POSITION
            SEPARATOR ', '
        )
    INTO v_columns
    FROM information_schema.KEY_COLUMN_USAGE k
    WHERE k.TABLE_SCHEMA = DATABASE()
      AND k.TABLE_NAME = p_table_name
      AND k.CONSTRAINT_NAME = 'PRIMARY';

    IF v_columns IS NOT NULL THEN
        RETURN v_columns;
    END IF;

    /*
     * ------------------------------------------------------------
     * STEP 2
     * UNIQUE INDEX
     * ------------------------------------------------------------
     */

    SELECT
        GROUP_CONCAT(
            CONCAT(
                CASE
                    WHEN p_alias IS NULL OR p_alias = ''
                    THEN ''
                    ELSE CONCAT(p_alias, '.')
                END,
                '`',
                s.COLUMN_NAME,
                '`'
            )
            ORDER BY s.SEQ_IN_INDEX
            SEPARATOR ', '
        )
    INTO v_columns
    FROM information_schema.STATISTICS s
    WHERE s.TABLE_SCHEMA = DATABASE()
      AND s.TABLE_NAME = p_table_name
      AND s.NON_UNIQUE = 0
      AND s.INDEX_NAME <> 'PRIMARY'
      AND s.INDEX_NAME =
      (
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