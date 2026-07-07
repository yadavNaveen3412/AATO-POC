<?php

return <<<'SQL'
DROP PROCEDURE IF EXISTS prepare_for_audit;

CREATE PROCEDURE prepare_for_audit(
    IN p_table_name VARCHAR(64)
)
proc: BEGIN

    DECLARE v_lock_name VARCHAR(255);
    DECLARE v_lock_result INT;

    DECLARE v_errno INT;
    DECLARE v_message TEXT;

    /*
    ------------------------------------------------------------
    Exception Handler
    ------------------------------------------------------------
    */

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN

        GET DIAGNOSTICS CONDITION 1
            v_errno = MYSQL_ERRNO,
            v_message = MESSAGE_TEXT;

        UPDATE audit_controls
        SET
            audit_status      = 'FAILED',
            retry_count       = retry_count + 1,
            last_error        = CONCAT('Error ', v_errno, ': ', v_message),
            last_error_at     = NOW()
        WHERE table_name = p_table_name;

        DO RELEASE_LOCK(v_lock_name);

        RESIGNAL;

    END;

    /*
    ------------------------------------------------------------
    Acquire Lock
    ------------------------------------------------------------
    */

    SET v_lock_name = CONCAT('prepare_audit_', p_table_name);

    SELECT GET_LOCK(v_lock_name, 30)
    INTO v_lock_result;

    IF v_lock_result <> 1 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Unable to acquire audit preparation lock.';
    END IF;


    /*
    ------------------------------------------------------------
    Mark PREPARING
    ------------------------------------------------------------
    */

    UPDATE audit_controls
    SET audit_status = 'PREPARING'
    WHERE table_name = p_table_name;

    /*
    ------------------------------------------------------------
    Build Audit Infrastructure
    ------------------------------------------------------------
    */

    CALL create_audit_table(p_table_name);

    CALL create_audit_triggers(p_table_name);

    /*
    ------------------------------------------------------------
    Update Metadata
    ------------------------------------------------------------
    */

    UPDATE audit_controls
    SET
        audit_table_created = TRUE,
        triggers_created = TRUE,
        audit_status = 'READY',
        schema_hash = get_schema_hash(p_table_name),
        retry_count = 0,
        last_error = NULL,
        last_error_at = NULL,
        last_prepared_at = NOW(),
        last_integrity_check = NOW()
    WHERE table_name = p_table_name;

    /*
    ------------------------------------------------------------
    Release Lock
    ------------------------------------------------------------
    */

    DO RELEASE_LOCK(v_lock_name);

END proc;
SQL;