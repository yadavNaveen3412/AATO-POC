<?php

return <<<'SQL'
DROP FUNCTION IF EXISTS get_changed_columns_details;

CREATE FUNCTION get_changed_columns_details(
    p_table_name VARCHAR(64)
)
RETURNS LONGTEXT
READS SQL DATA
BEGIN

    DECLARE v_expression LONGTEXT;

    SELECT
        CONCAT(
            'JSON_MERGE_PATCH(',

            GROUP_CONCAT(

                CONCAT(
                    'IF(',
                        'NOT (OLD.`', COLUMN_NAME, '` <=> NEW.`', COLUMN_NAME, '`),',
                        'JSON_OBJECT(''', COLUMN_NAME, ''', NEW.`', COLUMN_NAME, '`),',
                        'JSON_OBJECT()',
                    ')'
                )

                ORDER BY ORDINAL_POSITION

                SEPARATOR ', '

            ),

            ')'
        )

    INTO v_expression

    FROM information_schema.COLUMNS

    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = p_table_name;

    RETURN v_expression;

END;
SQL;