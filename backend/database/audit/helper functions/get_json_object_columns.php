<?php

return <<<'SQL'
DROP FUNCTION IF EXISTS get_json_object_columns;

CREATE FUNCTION get_json_object_columns(
    p_table_name VARCHAR(64),
    p_alias VARCHAR(10)
)
RETURNS LONGTEXT
READS SQL DATA
BEGIN

    DECLARE v_json_columns LONGTEXT;

    SELECT
        GROUP_CONCAT(
            CONCAT(
                '''',
                COLUMN_NAME,
                ''', ',
                p_alias,
                '.`',
                COLUMN_NAME,
                '`'
            )
            ORDER BY ORDINAL_POSITION
            SEPARATOR ', '
        )
    INTO v_json_columns
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = p_table_name;

    RETURN v_json_columns;

END;
SQL;