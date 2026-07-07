<?php

return <<<'SQL'
DROP FUNCTION IF EXISTS get_schema_hash;

CREATE FUNCTION get_schema_hash(p_table_name VARCHAR(64))
RETURNS VARCHAR(32)
READS SQL DATA
BEGIN
    DECLARE v_definition LONGTEXT;

    SELECT
        GROUP_CONCAT(
            CONCAT_WS('|',
                ORDINAL_POSITION,
                COLUMN_NAME,
                DATA_TYPE,
                COLUMN_TYPE,
                IS_NULLABLE,
                IFNULL(COLUMN_DEFAULT, 'NULL'),
                EXTRA
            )
            ORDER BY ORDINAL_POSITION
            SEPARATOR '||'
        )
    INTO v_definition
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = p_table_name;

    RETURN UPPER(MD5(IFNULL(v_definition, '')));
END;
SQL;
