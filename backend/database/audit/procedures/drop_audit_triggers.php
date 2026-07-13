<?php

return <<<'SQL'
DROP PROCEDURE IF EXISTS drop_audit_triggers;

CREATE PROCEDURE drop_audit_triggers(
    IN p_table_name VARCHAR(64)
)
proc: BEGIN

    DECLARE v_sql TEXT;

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

        RESIGNAL;

    END;

    /*
    ------------------------------------------------------------
    Drop AFTER INSERT Trigger
    ------------------------------------------------------------
    */

    SET v_sql = CONCAT(
        'DROP TRIGGER IF EXISTS `audit_',
        p_table_name,
        '_ai`'
    );

    PREPARE stmt FROM v_sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;

    /*
    ------------------------------------------------------------
    Drop AFTER UPDATE Trigger
    ------------------------------------------------------------
    */

    SET v_sql = CONCAT(
        'DROP TRIGGER IF EXISTS `audit_',
        p_table_name,
        '_au`'
    );

    PREPARE stmt FROM v_sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;

    /*
    ------------------------------------------------------------
    Drop AFTER DELETE Trigger
    ------------------------------------------------------------
    */

    SET v_sql = CONCAT(
        'DROP TRIGGER IF EXISTS `audit_',
        p_table_name,
        '_ad`'
    );

    PREPARE stmt FROM v_sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;

    /*
    ------------------------------------------------------------
    Update audit_controls
    ------------------------------------------------------------
    */

    UPDATE audit_controls
    SET
        triggers_created    = FALSE,
        audit_status        = 'READY',
        retry_count         = 0,
        last_error          = NULL,
        last_error_at       = NULL,
        last_integrity_check = NOW()
    WHERE table_name = p_table_name;

END proc;
SQL;