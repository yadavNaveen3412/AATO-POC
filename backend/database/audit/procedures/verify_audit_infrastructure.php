<?php

return <<<'SQL'
DROP PROCEDURE IF EXISTS verify_audit_infrastructure;

CREATE PROCEDURE verify_audit_infrastructure(
    IN p_table_name VARCHAR(64)
)
proc: BEGIN

    DECLARE v_audit_enabled BOOLEAN;
    DECLARE v_stored_hash CHAR(64);
    DECLARE v_current_hash CHAR(64);
    DECLARE v_number_of_columns INT;

    DECLARE v_audit_table_exists BOOLEAN DEFAULT FALSE;

    DECLARE v_insert_trigger_exists BOOLEAN DEFAULT FALSE;
    DECLARE v_update_trigger_exists BOOLEAN DEFAULT FALSE;
    DECLARE v_delete_trigger_exists BOOLEAN DEFAULT FALSE;

    /*
    ------------------------------------------------------------
    Verify audit_controls entry exists
    ------------------------------------------------------------
    */

    IF NOT EXISTS (
        SELECT 1
        FROM audit_controls
        WHERE table_name = p_table_name
    ) THEN

        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Table not found in audit_controls.';

    END IF;

    /*
    ------------------------------------------------------------
    Read current metadata
    ------------------------------------------------------------
    */

    SELECT
        audit_enabled,
        schema_hash
    INTO
        v_audit_enabled,
        v_stored_hash
    FROM audit_controls
    WHERE table_name = p_table_name;


    /*
    ------------------------------------------------------------
    Verify audit table
    ------------------------------------------------------------
    */

    SELECT EXISTS(
        SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = CONCAT('audit_', p_table_name)
    )
    INTO v_audit_table_exists;

    /*
    ------------------------------------------------------------
    Verify INSERT trigger
    ------------------------------------------------------------
    */

    SELECT EXISTS(
        SELECT 1
        FROM information_schema.triggers
        WHERE trigger_schema = DATABASE()
          AND trigger_name = CONCAT('audit_', p_table_name, '_ai')
    )
    INTO v_insert_trigger_exists;

    /*
    ------------------------------------------------------------
    Verify UPDATE trigger
    ------------------------------------------------------------
    */

    SELECT EXISTS(
        SELECT 1
        FROM information_schema.triggers
        WHERE trigger_schema = DATABASE()
          AND trigger_name = CONCAT('audit_', p_table_name, '_au')
    )
    INTO v_update_trigger_exists;

    /*
    ------------------------------------------------------------
    Verify DELETE trigger
    ------------------------------------------------------------
    */

    SELECT EXISTS(
        SELECT 1
        FROM information_schema.triggers
        WHERE trigger_schema = DATABASE()
          AND trigger_name = CONCAT('audit_', p_table_name, '_ad')
    )
    INTO v_delete_trigger_exists;

    /*
    ------------------------------------------------------------
    Verify schema hash
    ------------------------------------------------------------
    */

    SET v_current_hash = get_schema_hash(p_table_name);

    /*
    ------------------------------------------------------------
    Verify number of columns
    ------------------------------------------------------------
    */

    SELECT COUNT(*)
    INTO v_number_of_columns
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
    AND table_name = p_table_name;

    /*
    ------------------------------------------------------------
    Update audit_controls
    ------------------------------------------------------------
    */

    UPDATE audit_controls
    SET
        audit_table_created = v_audit_table_exists,

        triggers_created = (
            v_insert_trigger_exists
            AND v_update_trigger_exists
            AND v_delete_trigger_exists
        ),

        number_of_columns = v_number_of_columns,

        audit_status = CASE

            /*
            --------------------------------------------------------
            Auditing Enabled
            Expect:
                Audit Table
                All 3 Triggers
                Matching Schema
            --------------------------------------------------------
            */

            WHEN
                v_audit_enabled = TRUE
                AND v_audit_table_exists
                AND v_insert_trigger_exists
                AND v_update_trigger_exists
                AND v_delete_trigger_exists
                AND v_current_hash = v_stored_hash
            THEN 'READY'

            /*
            --------------------------------------------------------
            Auditing Disabled
            Expect:
                Audit Table
                NO Triggers
            --------------------------------------------------------
            */

            WHEN
                v_audit_enabled = FALSE
                AND v_audit_table_exists
                AND NOT v_insert_trigger_exists
                AND NOT v_update_trigger_exists
                AND NOT v_delete_trigger_exists
            THEN 'READY'

            /*
            --------------------------------------------------------
            Everything else is inconsistent
            --------------------------------------------------------
            */

            ELSE 'UNREADY'

        END,

        last_integrity_check = NOW()

    WHERE table_name = p_table_name;

END proc;
SQL;