<?php

return <<<'SQL'
DROP EVENT IF EXISTS integrity_event;

CREATE EVENT integrity_event
ON SCHEDULE EVERY 5 SECOND
DO
BEGIN

    DECLARE done INT DEFAULT FALSE;

    DECLARE v_table_name VARCHAR(64);
    DECLARE v_audit_enabled BOOLEAN;
    DECLARE v_audit_status VARCHAR(20);

    DECLARE cur CURSOR FOR
        SELECT table_name
        FROM audit_controls;

    DECLARE CONTINUE HANDLER FOR NOT FOUND
        SET done = TRUE;

    OPEN cur;

    integrity_loop: LOOP

        FETCH cur INTO v_table_name;

        IF done THEN
            LEAVE integrity_loop;
        END IF;

        CALL verify_audit_infrastructure(v_table_name);

        SELECT
            audit_enabled,
            audit_status
        INTO
            v_audit_enabled,
            v_audit_status
        FROM audit_controls
        WHERE table_name = v_table_name;

        IF v_audit_status <> 'READY' THEN

            IF v_audit_enabled THEN

                CALL prepare_for_audit(v_table_name);

            ELSE

                CALL drop_audit_triggers(v_table_name);

            END IF;

        END IF;

    END LOOP;

    CLOSE cur;

END;
SQL;