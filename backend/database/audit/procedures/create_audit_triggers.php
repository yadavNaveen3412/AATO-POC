<?php

return <<<'SQL'
DROP PROCEDURE IF EXISTS create_audit_triggers;

CREATE PROCEDURE create_audit_triggers(
    IN p_table_name VARCHAR(64)
)
proc:
BEGIN

    DECLARE v_table_name VARCHAR(64);

    DECLARE v_identity_columns_old TEXT;
    DECLARE v_identity_columns_new TEXT;

    DECLARE v_json_old LONGTEXT;
    DECLARE v_json_new LONGTEXT;

    DECLARE v_changed_columns LONGTEXT;

    DECLARE v_sql LONGTEXT;

    SET v_table_name = CONVERT(p_table_name USING utf8mb4);

    /*
     * ------------------------------------------------------------
     * Generate helper expressions
     * ------------------------------------------------------------
     */

    SET v_identity_columns_old =
        get_identity_column_names(v_table_name, 'OLD');

    SET v_identity_columns_new =
        get_identity_column_names(v_table_name, 'NEW');

    IF v_identity_columns_old IS NULL
       OR v_identity_columns_new IS NULL THEN

        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Business table has no PRIMARY KEY or UNIQUE index.';

    END IF;

    SET v_json_old =
        get_json_object_columns(v_table_name, 'OLD');

    SET v_json_new =
        get_json_object_columns(v_table_name, 'NEW');

    SET v_changed_columns =
        get_changed_columns_details(v_table_name);

    /*
     * ------------------------------------------------------------
     * Drop existing triggers
     * ------------------------------------------------------------
     */

    SET @sql = CONCAT(
        'DROP TRIGGER IF EXISTS `audit_',
        v_table_name,
        '_ai`'
    );

    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;

    SET @sql = CONCAT(
        'DROP TRIGGER IF EXISTS `audit_',
        v_table_name,
        '_au`'
    );

    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;

    SET @sql = CONCAT(
        'DROP TRIGGER IF EXISTS `audit_',
        v_table_name,
        '_ad`'
    );

    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;

    /*
     * ------------------------------------------------------------
     * AFTER INSERT
     * ------------------------------------------------------------
     */

    SET v_sql = CONCAT(

'CREATE TRIGGER `audit_', v_table_name, '_ai`
AFTER INSERT ON `', v_table_name, '`
FOR EACH ROW
BEGIN

    IF EXISTS (
        SELECT 1
        FROM audit_controls
        WHERE table_name = ''', v_table_name, '''
          AND audit_enabled = TRUE
          AND audit_status = ''READY''
    ) THEN

        INSERT INTO `audit_', v_table_name, '` (

            ', REPLACE(v_identity_columns_new, 'NEW.', ''), ',

            audit_action,
            audit_timestamp,
            db_user,
            app_user_id,
            app_username,
            old_row_data,
            new_row_data,
            changed_columns

        )

        VALUES (

            ', v_identity_columns_new, ',

            ''INSERT'',
            NOW(),
            USER(),
            @audit_user_id,
            @audit_username,
            NULL,
            JSON_OBJECT(', v_json_new, '),
            NULL

        );

    END IF;

END'

);

    PREPARE stmt FROM v_sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;

    /*
     * ------------------------------------------------------------
     * AFTER UPDATE
     * ------------------------------------------------------------
     */

    SET v_sql = CONCAT(

'CREATE TRIGGER `audit_', v_table_name, '_au`
AFTER UPDATE ON `', v_table_name, '`
FOR EACH ROW
BEGIN

    IF EXISTS (
        SELECT 1
        FROM audit_controls
        WHERE table_name = ''', v_table_name, '''
          AND audit_enabled = TRUE
          AND audit_status = ''READY''
    ) THEN

        INSERT INTO `audit_', v_table_name, '` (

            ', REPLACE(v_identity_columns_new, 'NEW.', ''), ',

            audit_action,
            audit_timestamp,
            db_user,
            app_user_id,
            app_username,
            old_row_data,
            new_row_data,
            changed_columns

        )

        VALUES (

            ', v_identity_columns_new, ',

            ''UPDATE'',
            NOW(),
            USER(),
            @audit_user_id,
            @audit_username,
            JSON_OBJECT(', v_json_old, '),
            JSON_OBJECT(', v_json_new, '),
            ', v_changed_columns, '

        );

    END IF;

END'

);

    PREPARE stmt FROM v_sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;

    /*
     * ------------------------------------------------------------
     * AFTER DELETE
     * ------------------------------------------------------------
     */

    SET v_sql = CONCAT(

'CREATE TRIGGER `audit_', v_table_name, '_ad`
AFTER DELETE ON `', v_table_name, '`
FOR EACH ROW
BEGIN

    IF EXISTS (
        SELECT 1
        FROM audit_controls
        WHERE table_name = ''', v_table_name, '''
          AND audit_enabled = TRUE
          AND audit_status = ''READY''
    ) THEN

        INSERT INTO `audit_', v_table_name, '` (

            ', REPLACE(v_identity_columns_old, 'OLD.', ''), ',

            audit_action,
            audit_timestamp,
            db_user,
            app_user_id,
            app_username,
            old_row_data,
            new_row_data,
            changed_columns

        )

        VALUES (

            ', v_identity_columns_old, ',

            ''DELETE'',
            NOW(),
            USER(),
            @audit_user_id,
            @audit_username,
            JSON_OBJECT(', v_json_old, '),
            NULL,
            NULL

        );

    END IF;

END'

);

    PREPARE stmt FROM v_sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;

END proc;
SQL;