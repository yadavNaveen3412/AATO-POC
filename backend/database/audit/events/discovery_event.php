<?php

return <<<'SQL'
DROP EVENT IF EXISTS discovery_event;

CREATE EVENT discovery_event
ON SCHEDULE EVERY 5 MINUTE
DO
BEGIN

    CALL sync_audit_system();

END;
SQL;