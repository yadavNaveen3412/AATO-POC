                                  [ SYSTEM DISCOVERY PHASE ]
                                              │
                                              ▼
                    Developer executes a standard DDL `CREATE TABLE` command.
                                              │
                                              ▼
       Background Discovery Engine scans the data dictionary (`information_schema`) periodically.
                                              │
                                              ▼
       Registers the new table into `audit_controls` table with auditing turned off by default (`0`).
                                              │
                                              ▼
                                   [ ACTIVATION PHASE ]
                                              │
                                              ▼
       Admin explicitly modifies the controls register: `SET audit_trail_on = 1` for a table.
                                              │
                                              ▼
     Orchestration Engine catches the flag change, compiles schema columns, and binds triggers.
                                              │
                                              ▼
                                   [ USER EXECUTION PHASE ]
                                              │
                                              ▼
        End-user or application initiates an `INSERT`, `UPDATE`, or `DELETE` mutation statement.
                                              │
                                              ▼
     Trigger intercepts the row, serializes the active states to JSON, and exits into a shared queue.
                                              │
                                              ▼
                                [ ASYNCHRONOUS LAZY FLUSH ]
                                              │
                                              ▼
     Asynchronous Builder checks the indexed pipeline queue. (Instantly exits if queue is empty).
                                              │
                                              ▼
   If data is present, the Builder checks if the target `_audit` table exists. If missing, it builds it.
                                              │
                                              ▼
      Flushes buffered JSON mutation logs into the target audit table in a single atomic batch.
                                              │
                                              ▼
               Purges processed records from the staging queue to maintain disk health.
