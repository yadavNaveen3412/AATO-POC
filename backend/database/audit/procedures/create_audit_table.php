<?php

return <<<'SQL'
DROP PROCEDURE IF EXISTS create_audit_table;

CREATE PROCEDURE create_audit_table(
    IN p_table_name VARCHAR(64)
)
proc:
BEGIN

    DECLARE v_sql LONGTEXT;
    DECLARE v_identity_columns TEXT;
    DECLARE v_table_exists INT DEFAULT 0;
    DECLARE v_table_name VARCHAR(64);

    SET v_table_name = CONVERT(p_table_name USING utf8mb4);

    /*
     * ------------------------------------------------------------
     * STEP 1
     * Check whether audit table already exists
     * ------------------------------------------------------------
     */

    SELECT COUNT(*)
    INTO v_table_exists
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = CONCAT('audit_', v_table_name);

    IF v_table_exists > 0 THEN
        LEAVE proc;
    END IF;

    /*
     * ------------------------------------------------------------
     * STEP 2
     * Fetch identity column definitions
     * ------------------------------------------------------------
     */

    SET v_identity_columns = get_identity_columns(v_table_name);

    IF v_identity_columns IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Business table has no PRIMARY KEY or UNIQUE index.';
    END IF;

    /*
     * ------------------------------------------------------------
     * STEP 3
     * Build CREATE TABLE statement
     * ------------------------------------------------------------
     */

    SET v_sql = CONCAT(

        'CREATE TABLE `audit_', v_table_name, '` (',

            '`audit_id` UUID NOT NULL DEFAULT UUID(),',

            v_identity_columns, ',',

            '`audit_action` ENUM(''INSERT'',''UPDATE'',''DELETE'') NOT NULL,',

            '`audit_timestamp` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,',

            '`db_user` VARCHAR(100) NOT NULL,',

            '`app_user_id` CHAR(36) NULL,',

            '`app_username` VARCHAR(255) NULL,',

            '`client_ip` VARCHAR(45) NULL,',

            '`user_agent` TEXT NULL,',

            '`old_row_data` JSON NULL,',

            '`new_row_data` JSON NULL,',

            '`changed_columns` JSON NULL,',

            'PRIMARY KEY (`audit_id`),',

            'INDEX `idx_audit_timestamp` (`audit_timestamp`)',

        ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'

    );

    /*
     * ------------------------------------------------------------
     * STEP 4
     * Execute dynamic SQL
     * ------------------------------------------------------------
     */

    PREPARE stmt FROM v_sql;

    EXECUTE stmt;

    DEALLOCATE PREPARE stmt;

    /*
     * ------------------------------------------------------------
     * STEP 5
     * Verify table creation
     * ------------------------------------------------------------
     */

    SELECT COUNT(*)
    INTO v_table_exists
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = CONCAT('audit_', v_table_name);

    IF v_table_exists = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Audit table creation failed.';
    END IF;

END proc;
SQL;