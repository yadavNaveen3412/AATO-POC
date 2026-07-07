<?php

return <<<'SQL'
DROP EVENT IF EXISTS integrity_event;

CREATE EVENT integrity_event
ON SCHEDULE EVERY 5 SECOND
DO
BEGIN

    DECLARE done INT DEFAULT FALSE;

    DECLARE v_table_name VARCHAR(64);

    DECLARE cur CURSOR FOR
        SELECT table_name
        FROM audit_controls
        WHERE audit_enabled = TRUE;

    DECLARE CONTINUE HANDLER FOR NOT FOUND
        SET done = TRUE;

    OPEN cur;

    integrity_loop: LOOP

        FETCH cur INTO v_table_name;

        IF done THEN
            LEAVE integrity_loop;
        END IF;

        CALL verify_audit_infrastructure(v_table_name);

        IF EXISTS (
            SELECT 1
            FROM audit_controls
            WHERE table_name = v_table_name
              AND audit_status <> 'READY'
        ) THEN

            CALL prepare_for_audit(v_table_name);

        END IF;

    END LOOP;

    CLOSE cur;

END;
SQL;