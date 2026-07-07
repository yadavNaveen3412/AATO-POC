# Database-Native Audit Trail Architecture
## Engineering Design Document — v2.0

**Stack:** MariaDB · Laravel (PHP) · React  
**Document type:** Architecture specification and implementation blueprint  
**Status:** Pre-implementation reference

---

## Table of Contents

1. [Executive Summary](#1-executive-summary)
2. [Design Goals and Constraints](#2-design-goals-and-constraints)
3. [System Components Overview](#3-system-components-overview)
4. [Database Schema](#4-database-schema)
5. [State Machine](#5-state-machine)
6. [Stored Procedures — Specification and Pseudocode](#6-stored-procedures--specification-and-pseudocode)
7. [Trigger Generation Algorithm](#7-trigger-generation-algorithm)
8. [Schema Hash Algorithm](#8-schema-hash-algorithm)
9. [Event Scheduler Design](#9-event-scheduler-design)
10. [Advisory Locking Strategy](#10-advisory-locking-strategy)
11. [Runtime Audit Flow](#11-runtime-audit-flow)
12. [Sequence Diagrams — All Workflows](#12-sequence-diagrams--all-workflows)
13. [Failure Recovery](#13-failure-recovery)
14. [Concurrency Model](#14-concurrency-model)
15. [Laravel Integration](#15-laravel-integration)
16. [React Frontend Contract](#16-react-frontend-contract)
17. [Example Scenarios — End to End](#17-example-scenarios--end-to-end)
18. [Edge Cases](#18-edge-cases)
19. [Performance Analysis](#19-performance-analysis)
20. [Future Extensibility](#20-future-extensibility)
21. [Implementation Checklist](#21-implementation-checklist)

---

## 1. Executive Summary

This document specifies a fully automated, database-native audit trail system for MariaDB. The system tracks INSERT, UPDATE, and DELETE operations on any business table, with per-table control over whether auditing is active.

### Core design decisions

**The database is the audit engine.** All audit infrastructure — tables, triggers, and events — lives inside MariaDB. Application code does not create or manage database objects. It only reads and writes configuration.

**DDL is always asynchronous.** Creating audit tables and triggers is a structural (DDL) operation. Because MariaDB prohibits DDL inside user transactions, all structural work is delegated to background database events that run outside user connection threads.

**Runtime auditing is synchronous and atomic.** When a user performs an INSERT, UPDATE, or DELETE, the trigger fires and writes the audit record inside the same transaction. Both the business change and the audit record commit together or neither commits. There is no queue, no delay, and no risk of losing audit records after a crash.

**No queue is required.** Queues are needed only when triggers must perform operations they are legally prohibited from doing (DDL). Since this system performs DDL in background events and simple INSERTs in triggers, no intermediate queue is needed.

**The system is self-healing.** Background integrity checks continuously verify that audit tables and triggers exist and are current. If anything is deleted, altered, or corrupted, the system detects it and rebuilds it automatically without administrator intervention.

---

## 2. Design Goals and Constraints

### Goals

| # | Goal | How achieved |
|---|---|---|
| G1 | Audit any business table with minimal manual work | Auto-discovery via Event Scheduler |
| G2 | Enable/disable auditing per table at runtime | `audit_enabled` flag; triggers always exist and check it |
| G3 | Capture both database user and application user | `USER()` + Laravel session variables |
| G4 | Capture old and new row state for every mutation | `OLD.*` and `NEW.*` serialised to JSON in triggers |
| G5 | Never lose an audit record after a committed business transaction | Synchronous trigger, same transaction |
| G6 | Automatically handle new tables | Discovery Event polls `information_schema` |
| G7 | Automatically handle schema changes | Integrity Event computes schema hash and rebuilds on mismatch |
| G8 | Automatically handle dropped or corrupted audit infrastructure | Integrity Event verifies and repairs |
| G9 | Observable system state | `audit_controls` exposes full lifecycle metadata |
| G10 | Safe to run all setup procedures multiple times | All procedures are idempotent |

### Constraints (MariaDB-specific)

| Constraint | Implication |
|---|---|
| No DDL triggers (`AFTER CREATE TABLE`, `AFTER DROP TABLE`) | Cannot react to schema changes in real time; must poll |
| No `JSON_OBJECT(*)` shorthand | Must dynamically build `JSON_OBJECT(col1, val1, ...)` from `information_schema` |
| Triggers cannot execute DDL | Audit tables and triggers must be created in background events, not inside triggers |
| Event Scheduler minimum interval is 1 second | Cannot poll faster than once per second |
| Dynamic SQL requires prepared statements | All generated DDL must use `PREPARE / EXECUTE / DEALLOCATE` |
| `SET GLOBAL event_scheduler` requires `SYSTEM_VARIABLES_ADMIN` or `SUPER` | Laravel DB user must have this privilege, or `my.cnf` must set it as primary |

---

## 3. System Components Overview

```mermaid
graph TD
    subgraph Application["Application Layer"]
        React["React UI\nToggle audit_enabled"]
        Laravel["Laravel API\nSet session vars\nCall sync endpoint"]
    end

    subgraph DB["MariaDB — Audit Engine"]
        AC["audit_controls\nMaster configuration table"]
        AT["audit_<table>\nOne per business table"]
        BT["Business tables\n(users, orders, ...)"]

        subgraph Events["Background Events"]
            DE["Discovery Event\nEvery 5 min\nsync_audit_system()"]
            IE["Integrity Event\nEvery 5 sec\ncheck_integrity()"]
        end

        subgraph Procedures["Stored Procedures"]
            SAS["sync_audit_system()"]
            PFA["prepare_for_audit(table)"]
            CI["check_integrity()"]
            CALC["calculate_schema_hash(table)"]
            CAT["create_audit_table(table)"]
            CBT["create_business_triggers(table)"]
            DBT["drop_business_triggers(table)"]
        end

        subgraph Triggers["Triggers (per business table)"]
            TI["table_ai  AFTER INSERT"]
            TU["table_au  AFTER UPDATE"]
            TD["table_ad  AFTER DELETE"]
        end
    end

    React -->|"UPDATE audit_controls\nSET audit_enabled = ?"| AC
    Laravel -->|"SET @audit_user_id\n@audit_username"| DB
    Laravel -->|"CALL sync_audit_system()"| SAS

    DE -->|"calls"| SAS
    IE -->|"calls"| CI
    CI -->|"calls when needed"| PFA
    PFA -->|"calls"| CAT
    PFA -->|"calls"| CBT
    PFA -->|"calls"| CALC

    BT -->|"INSERT/UPDATE/DELETE"| Triggers
    Triggers -->|"INSERT audit record"| AT
    Triggers -->|"reads"| AC
```

### Responsibility boundaries

| Layer | Allowed to do | Not allowed to do |
|---|---|---|
| React | Read `audit_controls`, write `audit_enabled` | Any other DB operation |
| Laravel API | Set session variables, call sync procedure, expose CRUD | Create tables, create triggers, manage events |
| Triggers | INSERT into audit table (DML) | CREATE TABLE, ALTER TABLE (DDL) |
| Background Events | Call procedures that do DDL | Write business data |
| Stored Procedures | Any DDL via prepared statements | Interact with application layer |

---

## 4. Database Schema

### 4.1 `audit_controls`

```mermaid
erDiagram
    AUDIT_CONTROLS {
        varchar_64 table_name PK "Business table name"
        boolean audit_enabled "Admin toggle — only field React writes"
        enum audit_status "DISCOVERED | PREPARING | READY | DISABLED | REBUILD_REQUIRED | FAILED"
        boolean audit_table_created "Infrastructure verification flag"
        boolean triggers_created "Infrastructure verification flag"
        int number_of_columns "Cached column count"
        varchar_32 schema_hash "MD5 fingerprint of column profile"
        int retry_count "Consecutive preparation failures"
        text last_error "Latest error message from failed prepare"
        timestamp last_error_at "When the last error occurred"
        timestamp last_prepared_at "Last successful prepare_for_audit() completion"
        timestamp last_integrity_check "Last time Integrity Event examined this row"
        timestamp created_at "Row creation time"
        timestamp updated_at "Last modification time"
    }
```

```sql
CREATE TABLE audit_controls (
    table_name           VARCHAR(64)   NOT NULL,
    audit_enabled        TINYINT(1)    NOT NULL DEFAULT 0,
    audit_status         ENUM(
                           'DISCOVERED',
                           'PREPARING',
                           'READY',
                           'DISABLED',
                           'REBUILD_REQUIRED',
                           'FAILED'
                         ) NOT NULL DEFAULT 'DISCOVERED',
    audit_table_created  TINYINT(1)    NOT NULL DEFAULT 0,
    triggers_created     TINYINT(1)    NOT NULL DEFAULT 0,
    number_of_columns    INT           NOT NULL DEFAULT 0,
    schema_hash          VARCHAR(32)       NULL DEFAULT NULL,
    retry_count          INT           NOT NULL DEFAULT 0,
    last_error           TEXT              NULL DEFAULT NULL,
    last_error_at        TIMESTAMP         NULL DEFAULT NULL,
    last_prepared_at     TIMESTAMP         NULL DEFAULT NULL,
    last_integrity_check TIMESTAMP         NULL DEFAULT NULL,
    created_at           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                              ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (table_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**Design notes:**

- `audit_enabled` is the only column that the React frontend (via Laravel) ever writes to. All other columns are written exclusively by stored procedures.
- `audit_status` describes business state (is this table being audited?). The boolean flags describe technical state (does the infrastructure exist?). Both are needed independently — you can have `audit_status = PREPARING` with `audit_table_created = TRUE` and `triggers_created = FALSE`, which tells the Integrity Event exactly what is missing without re-checking everything.
- `schema_hash` is `NULL` until the first successful `prepare_for_audit()`. The Integrity Event treats a `NULL` hash as "never computed" and schedules a prepare.
- `retry_count` increments on every failed `prepare_for_audit()`. It does not reset until the next successful prepare. This allows an administrator to see at a glance how many consecutive failures have occurred.

---

### 4.2 `audit_<table>` — Per-table audit tables

Each business table gets its own audit table. They are created lazily on first preparation.

```sql
-- Example for the `users` business table:
CREATE TABLE IF NOT EXISTS audit_users (
    audit_id            BIGINT        NOT NULL AUTO_INCREMENT,
    record_id           BIGINT        NOT NULL,   -- PK of the original row
    audit_action        VARCHAR(10)   NOT NULL,   -- INSERT | UPDATE | DELETE
    audit_timestamp     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    db_user             VARCHAR(100)  NOT NULL,   -- USER()
    app_user_id         BIGINT            NULL,   -- @audit_user_id (session var)
    app_username        VARCHAR(255)      NULL,   -- @audit_username (session var)
    old_row_data        JSON              NULL,   -- NULL for INSERT
    new_row_data        JSON              NULL,   -- NULL for DELETE
    PRIMARY KEY (audit_id),
    INDEX idx_record_id (record_id),
    INDEX idx_audit_timestamp (audit_timestamp)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**Design notes:**

- `record_id` stores the primary key of the original row. This allows efficient history lookups (`WHERE record_id = 42`) without parsing JSON.
- `old_row_data` is `NULL` for INSERT operations (no previous state).
- `new_row_data` is `NULL` for DELETE operations (no subsequent state).
- Both columns are populated for UPDATE operations, capturing the full before and after state.
- The audit table is never listed in `audit_controls` — the Discovery Event explicitly ignores tables prefixed with `audit_`.

---

## 5. State Machine

Every row in `audit_controls` moves through a defined lifecycle. No transition is possible outside this machine.

```mermaid
stateDiagram-v2
    [*] --> DISCOVERED : Discovery Event\nfinds new table

    DISCOVERED --> PREPARING : Admin sets\naudit_enabled = TRUE\n(via React UI)

    PREPARING --> READY : prepare_for_audit()\nsucceeds — all\ninfrastructure verified

    PREPARING --> FAILED : prepare_for_audit()\nthrows error

    FAILED --> PREPARING : Integrity Event\nretries after\ncooldown

    READY --> REBUILD_REQUIRED : Integrity Event\ndetects schema\nhash mismatch

    REBUILD_REQUIRED --> PREPARING : Integrity Event\nschedules rebuild

    READY --> DISABLED : Admin sets\naudit_enabled = FALSE

    DISABLED --> PREPARING : Admin sets\naudit_enabled = TRUE\nagain

    DISCOVERED --> DISCOVERED : Discovery Event\nruns again — row\nalready exists, skips

    note right of PREPARING
        audit_table_created and
        triggers_created flags
        track partial progress
        within this state
    end note

    note right of READY
        Triggers are live.
        Audit records are
        written atomically
        with business data.
    end note

    note right of DISABLED
        Triggers still exist.
        They check audit_enabled
        at runtime and skip
        if FALSE. No DDL needed.
    end note
```

### State transition table

| From | To | Trigger | Who performs it |
|---|---|---|---|
| — | `DISCOVERED` | Discovery Event finds table in `information_schema` | `sync_audit_system()` |
| `DISCOVERED` | `PREPARING` | Admin sets `audit_enabled = TRUE` | Laravel API (writes `audit_enabled`); Integrity Event sees it and transitions status |
| `PREPARING` | `READY` | `prepare_for_audit()` completes successfully | `prepare_for_audit()` |
| `PREPARING` | `FAILED` | `prepare_for_audit()` catches an exception | `prepare_for_audit()` error handler |
| `FAILED` | `PREPARING` | Integrity Event retry after cooldown | `check_integrity()` |
| `READY` | `REBUILD_REQUIRED` | Integrity Event detects schema hash mismatch | `check_integrity()` |
| `REBUILD_REQUIRED` | `PREPARING` | Integrity Event immediately schedules rebuild | `check_integrity()` |
| `READY` | `DISABLED` | Admin sets `audit_enabled = FALSE` | Laravel API (writes `audit_enabled`); Integrity Event transitions status |
| `DISABLED` | `PREPARING` | Admin sets `audit_enabled = TRUE` again | Laravel API (writes `audit_enabled`); Integrity Event transitions status |

### Why `DISABLED` keeps triggers alive

When an admin disables auditing, dropping the triggers would require DDL — which is asynchronous, takes time, and creates a window where re-enabling auditing would require another prepare cycle. Instead, triggers always exist once created. They check `audit_enabled` at the top of their body. If `FALSE`, they exit immediately at negligible cost (a single indexed row read). This makes enable/disable instant — it is just a flag update with no DDL involved.

---

## 6. Stored Procedures — Specification and Pseudocode

### 6.1 `sync_audit_system()`

**Called by:** Discovery Event (every 5 minutes), Laravel API endpoint (on demand after migrations), Artisan command.

**Purpose:** Synchronises `audit_controls` with the current state of `information_schema.TABLES`. Inserts rows for newly discovered tables. Removes rows for tables that no longer exist. Updates schema metadata for existing rows.

**Idempotent:** Yes. Running multiple times produces the same result.

```
PROCEDURE sync_audit_system()

BEGIN

  -- Step 1: Insert newly discovered business tables
  -- Ignores: tables beginning with 'audit_'
  -- Ignores: audit_controls itself
  -- Ignores: migration tracking tables (migrations)
  -- Ignores: tables already registered

  INSERT INTO audit_controls (table_name, audit_enabled, audit_status, schema_hash, number_of_columns)
  SELECT
    t.TABLE_NAME,
    FALSE,
    'DISCOVERED',
    calculate_schema_hash(t.TABLE_NAME),
    count_columns(t.TABLE_NAME)
  FROM information_schema.TABLES t
  WHERE t.TABLE_SCHEMA = DATABASE()
    AND t.TABLE_NAME NOT LIKE 'audit\_%'
    AND t.TABLE_NAME NOT IN ('audit_controls', 'migrations', 'failed_jobs', 'password_resets')
    AND t.TABLE_NAME NOT IN (SELECT table_name FROM audit_controls)

  -- Step 2: Remove rows for tables that have been dropped
  DELETE FROM audit_controls
  WHERE table_name NOT IN (
    SELECT TABLE_NAME
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
  )

  -- Note: deleting from audit_controls does NOT drop the audit_ table or its triggers.
  -- Those are cleaned up separately by check_integrity() when it detects the business
  -- table is gone.

END
```

**Performance note:** Both operations use `information_schema.TABLES`, which is a memory-resident metadata view in MariaDB. On a schema with 50 tables, this procedure typically completes in under 5 milliseconds.

---

### 6.2 `prepare_for_audit(p_table_name)`

**Called by:** `check_integrity()` when a table has `audit_status IN ('PREPARING', 'REBUILD_REQUIRED')`.

**Purpose:** Creates the audit table and all three triggers for a given business table. Updates `audit_controls` metadata on completion. On failure, records the error and increments `retry_count`.

**Idempotent:** Yes. Uses `CREATE TABLE IF NOT EXISTS` and `CREATE OR REPLACE TRIGGER`.

**Critical:** This is the only procedure that performs DDL. All DDL goes through this single chokepoint.

```
PROCEDURE prepare_for_audit(p_table_name VARCHAR(64))

BEGIN

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    -- Capture the error details
    GET DIAGNOSTICS CONDITION 1
      v_error_msg = MESSAGE_TEXT;

    -- Record failure state
    UPDATE audit_controls SET
      audit_status  = 'FAILED',
      retry_count   = retry_count + 1,
      last_error    = v_error_msg,
      last_error_at = NOW()
    WHERE table_name = p_table_name;

    RESIGNAL;  -- Re-raise so the caller's event log captures it too
  END;

  -- Step 1: Acquire advisory lock to prevent concurrent preparation
  -- Lock name is deterministic: 'audit_prep_<tablename>'
  -- Timeout: 0 seconds (do not wait; if locked, another instance is already working)
  IF GET_LOCK(CONCAT('audit_prep_', p_table_name), 0) = 0 THEN
    -- Another event cycle is already preparing this table. Exit cleanly.
    LEAVE prepare_for_audit;
  END IF;

  -- Step 2: Set status to PREPARING (idempotent if already PREPARING)
  UPDATE audit_controls SET audit_status = 'PREPARING'
  WHERE table_name = p_table_name;

  -- Step 3: Compute fresh schema hash
  SET v_hash = calculate_schema_hash(p_table_name);
  SET v_col_count = count_columns(p_table_name);

  -- Step 4: Create audit table if it does not exist
  IF (SELECT audit_table_created FROM audit_controls WHERE table_name = p_table_name) = FALSE THEN
    CALL create_audit_table(p_table_name);
    UPDATE audit_controls SET audit_table_created = TRUE WHERE table_name = p_table_name;
  END IF;

  -- Step 5: Drop existing triggers if schema hash has changed
  --         (regeneration required to pick up new/removed columns)
  IF (SELECT schema_hash FROM audit_controls WHERE table_name = p_table_name) != v_hash THEN
    CALL drop_business_triggers(p_table_name);
    UPDATE audit_controls SET triggers_created = FALSE WHERE table_name = p_table_name;
  END IF;

  -- Step 6: Create triggers if they do not exist
  IF (SELECT triggers_created FROM audit_controls WHERE table_name = p_table_name) = FALSE THEN
    CALL create_business_triggers(p_table_name);
    UPDATE audit_controls SET triggers_created = TRUE WHERE table_name = p_table_name;
  END IF;

  -- Step 7: Update metadata and mark READY
  UPDATE audit_controls SET
    audit_status     = 'READY',
    schema_hash      = v_hash,
    number_of_columns = v_col_count,
    retry_count      = 0,
    last_error       = NULL,
    last_error_at    = NULL,
    last_prepared_at = NOW()
  WHERE table_name = p_table_name;

  -- Step 8: Release advisory lock
  DO RELEASE_LOCK(CONCAT('audit_prep_', p_table_name));

END
```

---

### 6.3 `check_integrity()`

**Called by:** Integrity Event (every 5 seconds).

**Purpose:** The central health-check loop. Examines every row in `audit_controls` and acts on the current state. This is the procedure that drives all state transitions except the initial `audit_enabled = TRUE` write from the admin.

```
PROCEDURE check_integrity()

BEGIN

  -- Iterate over all rows in audit_controls
  OPEN cursor FOR SELECT * FROM audit_controls;

  FOR EACH row IN cursor DO

    UPDATE audit_controls SET last_integrity_check = NOW() WHERE table_name = row.table_name;

    -- ─── Case 1: Business table has been dropped ───────────────────────────
    IF table_does_not_exist_in_information_schema(row.table_name) THEN

      -- Drop orphaned triggers (if any remain on the dropped table — MariaDB may
      -- have dropped them automatically, but clean up explicitly to be safe)
      CALL drop_business_triggers(row.table_name);  -- no-op if already gone

      -- Remove from audit_controls
      -- The audit_ table is retained intentionally: historical records are preserved.
      -- An administrator can archive or drop the audit table manually.
      DELETE FROM audit_controls WHERE table_name = row.table_name;

      CONTINUE;
    END IF;

    -- ─── Case 2: Auditing is enabled but status is DISCOVERED ──────────────
    -- This happens when an admin enables auditing on a table before the
    -- Integrity Event has first processed it.
    IF row.audit_enabled = TRUE AND row.audit_status = 'DISCOVERED' THEN
      UPDATE audit_controls SET audit_status = 'PREPARING' WHERE table_name = row.table_name;
      CALL prepare_for_audit(row.table_name);
      CONTINUE;
    END IF;

    -- ─── Case 3: Auditing just enabled — move to PREPARING ─────────────────
    IF row.audit_enabled = TRUE AND row.audit_status = 'DISABLED' THEN
      UPDATE audit_controls SET audit_status = 'PREPARING' WHERE table_name = row.table_name;
      CALL prepare_for_audit(row.table_name);
      CONTINUE;
    END IF;

    -- ─── Case 4: Auditing just disabled — move to DISABLED ─────────────────
    IF row.audit_enabled = FALSE AND row.audit_status = 'READY' THEN
      UPDATE audit_controls SET audit_status = 'DISABLED' WHERE table_name = row.table_name;
      -- Triggers remain. They will check audit_enabled at runtime and skip.
      CONTINUE;
    END IF;

    -- ─── Case 5: Stuck in PREPARING — attempt prepare (lock prevents double work)
    IF row.audit_status = 'PREPARING' THEN
      CALL prepare_for_audit(row.table_name);
      CONTINUE;
    END IF;

    -- ─── Case 6: Schema hash mismatch (schema changed) ────────────────────
    IF row.audit_status = 'READY' THEN
      SET v_current_hash = calculate_schema_hash(row.table_name);
      IF v_current_hash != row.schema_hash THEN
        UPDATE audit_controls SET audit_status = 'REBUILD_REQUIRED' WHERE table_name = row.table_name;
        CALL prepare_for_audit(row.table_name);
        CONTINUE;
      END IF;
    END IF;

    -- ─── Case 7: Infrastructure verification for READY tables ─────────────
    -- Even if hash matches, verify the physical objects still exist
    IF row.audit_status = 'READY' THEN

      IF audit_table_is_missing(row.table_name) THEN
        UPDATE audit_controls SET audit_table_created = FALSE WHERE table_name = row.table_name;
        UPDATE audit_controls SET audit_status = 'PREPARING' WHERE table_name = row.table_name;
        CALL prepare_for_audit(row.table_name);
        CONTINUE;
      END IF;

      IF any_trigger_is_missing(row.table_name) THEN
        UPDATE audit_controls SET triggers_created = FALSE WHERE table_name = row.table_name;
        UPDATE audit_controls SET audit_status = 'PREPARING' WHERE table_name = row.table_name;
        CALL prepare_for_audit(row.table_name);
        CONTINUE;
      END IF;

    END IF;

    -- ─── Case 8: Retry FAILED tables (with exponential-style cooldown) ─────
    IF row.audit_status = 'FAILED' THEN
      -- Only retry if enough time has passed since the last error
      -- Cooldown: MIN(retry_count * 30 seconds, 300 seconds)
      SET v_cooldown_seconds = LEAST(row.retry_count * 30, 300);
      IF TIMESTAMPDIFF(SECOND, row.last_error_at, NOW()) >= v_cooldown_seconds THEN
        UPDATE audit_controls SET audit_status = 'PREPARING' WHERE table_name = row.table_name;
        CALL prepare_for_audit(row.table_name);
      END IF;
      CONTINUE;
    END IF;

    -- ─── Case 9: REBUILD_REQUIRED — trigger prepare ────────────────────────
    IF row.audit_status = 'REBUILD_REQUIRED' THEN
      CALL prepare_for_audit(row.table_name);
      CONTINUE;
    END IF;

  END FOR;

  CLOSE cursor;

END
```

---

### 6.4 `calculate_schema_hash(p_table_name)` → `VARCHAR(32)`

**Purpose:** Returns an MD5 fingerprint that uniquely represents the current column profile of a table. If the hash changes between two calls, the schema has been altered.

```
FUNCTION calculate_schema_hash(p_table_name VARCHAR(64)) RETURNS VARCHAR(32)

BEGIN

  -- Concatenate: column_name | data_type | ordinal_position
  -- ORDER BY ordinal_position ensures that reordering columns (which is
  -- semantically a schema change) also changes the hash.
  -- Column type changes and additions/removals all change the hash.

  SELECT MD5(
    GROUP_CONCAT(
      CONCAT(COLUMN_NAME, '|', DATA_TYPE, '|', ORDINAL_POSITION)
      ORDER BY ORDINAL_POSITION
      SEPARATOR ','
    )
  )
  INTO v_hash
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = p_table_name;

  RETURN COALESCE(v_hash, '');

END
```

**What the hash covers:**

| Change type | Hash changes? | System response |
|---|---|---|
| Column added | Yes | Triggers regenerated |
| Column dropped | Yes | Triggers regenerated |
| Column renamed | Yes | Triggers regenerated |
| Column type changed | Yes | Triggers regenerated |
| Column reordered | Yes | Triggers regenerated |
| Index added/dropped | No | No action needed — triggers don't use indexes |
| Row data changed | No | Not a schema change |

---

### 6.5 `create_audit_table(p_table_name)`

**Purpose:** Creates the `audit_<table>` table using `CREATE TABLE IF NOT EXISTS`. Idempotent.

```
PROCEDURE create_audit_table(p_table_name VARCHAR(64))

BEGIN

  SET @audit_table = CONCAT('audit_', p_table_name);

  SET @ddl = CONCAT(
    'CREATE TABLE IF NOT EXISTS ', @audit_table, ' (',
      'audit_id         BIGINT        NOT NULL AUTO_INCREMENT, ',
      'record_id        BIGINT        NOT NULL, ',
      'audit_action     VARCHAR(10)   NOT NULL, ',
      'audit_timestamp  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP, ',
      'db_user          VARCHAR(100)  NOT NULL, ',
      'app_user_id      BIGINT            NULL DEFAULT NULL, ',
      'app_username     VARCHAR(255)      NULL DEFAULT NULL, ',
      'old_row_data     JSON              NULL DEFAULT NULL, ',
      'new_row_data     JSON              NULL DEFAULT NULL, ',
      'PRIMARY KEY (audit_id), ',
      'INDEX idx_record_id (record_id), ',
      'INDEX idx_audit_timestamp (audit_timestamp) ',
    ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
  );

  PREPARE stmt FROM @ddl;
  EXECUTE stmt;
  DEALLOCATE PREPARE stmt;

END
```

---

### 6.6 `create_business_triggers(p_table_name)`

**Purpose:** Generates and deploys three triggers on the business table. This is the most complex procedure. See Section 7 for the full trigger generation algorithm.

```
PROCEDURE create_business_triggers(p_table_name VARCHAR(64))

BEGIN

  -- Build JSON_OBJECT(...) expressions from information_schema
  CALL build_json_new_expression(p_table_name, @json_new);
  CALL build_json_old_expression(p_table_name, @json_old);

  -- Identify the primary key column (for record_id)
  SELECT COLUMN_NAME INTO @pk_col
  FROM information_schema.KEY_COLUMN_USAGE
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = p_table_name
    AND CONSTRAINT_NAME = 'PRIMARY'
  LIMIT 1;

  -- Deploy AFTER INSERT trigger
  CALL deploy_insert_trigger(p_table_name, @pk_col, @json_new);

  -- Deploy AFTER UPDATE trigger
  CALL deploy_update_trigger(p_table_name, @pk_col, @json_old, @json_new);

  -- Deploy AFTER DELETE trigger
  CALL deploy_delete_trigger(p_table_name, @pk_col, @json_old);

END
```

---

### 6.7 `drop_business_triggers(p_table_name)`

**Purpose:** Drops the three audit triggers for a given business table. Uses `DROP TRIGGER IF EXISTS` so it is safe to call even if triggers do not exist.

```
PROCEDURE drop_business_triggers(p_table_name VARCHAR(64))

BEGIN

  SET @t1 = CONCAT('DROP TRIGGER IF EXISTS ', p_table_name, '_ai');
  SET @t2 = CONCAT('DROP TRIGGER IF EXISTS ', p_table_name, '_au');
  SET @t3 = CONCAT('DROP TRIGGER IF EXISTS ', p_table_name, '_ad');

  PREPARE s1 FROM @t1; EXECUTE s1; DEALLOCATE PREPARE s1;
  PREPARE s2 FROM @t2; EXECUTE s2; DEALLOCATE PREPARE s2;
  PREPARE s3 FROM @t3; EXECUTE s3; DEALLOCATE PREPARE s3;

END
```

---

## 7. Trigger Generation Algorithm

This is the most intricate part of the system. Triggers cannot be written as static SQL because the column list is unknown at migration time. They must be generated dynamically for each business table.

### 7.1 Building the JSON expression

MariaDB does not support `JSON_OBJECT(*)`. The trigger body must contain an explicit `JSON_OBJECT('col1', NEW.col1, 'col2', NEW.col2, ...)`.

```
FUNCTION build_json_new_expression(p_table_name) RETURNS TEXT

  SELECT GROUP_CONCAT(
    CONCAT('''', COLUMN_NAME, ''', NEW.', COLUMN_NAME)
    ORDER BY ORDINAL_POSITION
    SEPARATOR ', '
  )
  INTO v_expr
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = p_table_name;

  RETURN CONCAT('JSON_OBJECT(', v_expr, ')');

  -- Example output for a table with columns (id, name, email):
  -- JSON_OBJECT('id', NEW.id, 'name', NEW.name, 'email', NEW.email)
```

The OLD expression follows the same pattern but uses `OLD.` instead of `NEW.`.

### 7.2 AFTER INSERT trigger template

```sql
CREATE OR REPLACE TRIGGER <table>_ai
AFTER INSERT ON <table>
FOR EACH ROW
BEGIN
  IF (SELECT audit_enabled FROM audit_controls WHERE table_name = '<table>') = 1 THEN
    INSERT INTO audit_<table>
      (record_id, audit_action, db_user, app_user_id, app_username, old_row_data, new_row_data)
    VALUES
      (NEW.<pk_col>, 'INSERT', USER(), @audit_user_id, @audit_username,
       NULL,
       JSON_OBJECT('<col1>', NEW.<col1>, '<col2>', NEW.<col2>, ...));
  END IF;
END;
```

### 7.3 AFTER UPDATE trigger template

```sql
CREATE OR REPLACE TRIGGER <table>_au
AFTER UPDATE ON <table>
FOR EACH ROW
BEGIN
  IF (SELECT audit_enabled FROM audit_controls WHERE table_name = '<table>') = 1 THEN
    INSERT INTO audit_<table>
      (record_id, audit_action, db_user, app_user_id, app_username, old_row_data, new_row_data)
    VALUES
      (NEW.<pk_col>, 'UPDATE', USER(), @audit_user_id, @audit_username,
       JSON_OBJECT('<col1>', OLD.<col1>, '<col2>', OLD.<col2>, ...),
       JSON_OBJECT('<col1>', NEW.<col1>, '<col2>', NEW.<col2>, ...));
  END IF;
END;
```

### 7.4 AFTER DELETE trigger template

```sql
CREATE OR REPLACE TRIGGER <table>_ad
AFTER DELETE ON <table>
FOR EACH ROW
BEGIN
  IF (SELECT audit_enabled FROM audit_controls WHERE table_name = '<table>') = 1 THEN
    INSERT INTO audit_<table>
      (record_id, audit_action, db_user, app_user_id, app_username, old_row_data, new_row_data)
    VALUES
      (OLD.<pk_col>, 'DELETE', USER(), @audit_user_id, @audit_username,
       JSON_OBJECT('<col1>', OLD.<col1>, '<col2>', OLD.<col2>, ...),
       NULL);
  END IF;
END;
```

### 7.5 Trigger generation flowchart

```mermaid
flowchart TD
    A["create_business_triggers(table)"] --> B["Query information_schema.COLUMNS\nORDER BY ORDINAL_POSITION"]
    B --> C["Build NEW JSON expression\nGROUP_CONCAT with NEW.col"]
    B --> D["Build OLD JSON expression\nGROUP_CONCAT with OLD.col"]
    B --> E["Find PRIMARY KEY column\nfrom KEY_COLUMN_USAGE"]
    C & D & E --> F["Assemble INSERT trigger string\nvia CONCAT"]
    F --> G["PREPARE stmt FROM @trig_ins\nEXECUTE stmt\nDEALLOCATE PREPARE stmt"]
    G --> H["Assemble UPDATE trigger string"]
    H --> I["PREPARE / EXECUTE / DEALLOCATE"]
    I --> J["Assemble DELETE trigger string"]
    J --> K["PREPARE / EXECUTE / DEALLOCATE"]
    K --> L["UPDATE audit_controls\nSET triggers_created = TRUE"]
```

### 7.6 Table with composite primary key

If a business table has a composite primary key (e.g. `PRIMARY KEY (user_id, role_id)`), there is no single column to store as `record_id`. The procedure should handle this by:

1. Checking `KEY_COLUMN_USAGE` for rows where `CONSTRAINT_NAME = 'PRIMARY'` ordered by `ORDINAL_POSITION`.
2. If more than one column is returned, serialise all PK columns into `record_id` as a JSON string: `JSON_OBJECT('user_id', NEW.user_id, 'role_id', NEW.role_id)`.
3. In this case, `record_id` should be declared as `VARCHAR(512)` instead of `BIGINT` on the audit table.

This is an edge case that should be detected during `create_audit_table()` — the column type decision for `record_id` must be made before creating the audit table.

---

## 8. Schema Hash Algorithm

### Full specification

```
INPUT:  p_table_name — the name of the business table
OUTPUT: 32-character hexadecimal MD5 hash string

ALGORITHM:

1. Query information_schema.COLUMNS for the table
   Filter: TABLE_SCHEMA = DATABASE(), TABLE_NAME = p_table_name
   Select: COLUMN_NAME, DATA_TYPE, ORDINAL_POSITION
   Order:  ORDINAL_POSITION ASC

2. For each column, build a segment:
   segment = COLUMN_NAME + '|' + DATA_TYPE + '|' + ORDINAL_POSITION

3. Join all segments with ',' as separator:
   combined = segment1 + ',' + segment2 + ',' + ... + segmentN

4. Compute: hash = MD5(combined)

5. Return hash

EXAMPLE:
  Table: users (id INT, name VARCHAR, email VARCHAR, created_at TIMESTAMP)

  Segments:
    'id|int|1'
    'name|varchar|2'
    'email|varchar|3'
    'created_at|timestamp|4'

  Combined: 'id|int|1,name|varchar|2,email|varchar|3,created_at|timestamp|4'

  Hash: MD5('id|int|1,name|varchar|2,email|varchar|3,created_at|timestamp|4')
        = 'a3f2c8e...'  (32-char hex)
```

### Edge cases

| Scenario | Hash behaviour | System response |
|---|---|---|
| `ALTER TABLE ADD COLUMN phone` | Hash changes (new segment appended) | Rebuild triggered |
| `ALTER TABLE DROP COLUMN email` | Hash changes (segment removed) | Rebuild triggered |
| `ALTER TABLE MODIFY COLUMN name TEXT` | Hash changes (DATA_TYPE changes) | Rebuild triggered |
| `ALTER TABLE RENAME COLUMN name TO full_name` | Hash changes (COLUMN_NAME changes) | Rebuild triggered |
| `ALTER TABLE ADD INDEX idx_email (email)` | Hash unchanged (indexes not in COLUMNS) | No action |
| `UPDATE users SET name = 'test'` | Hash unchanged (data, not schema) | No action |
| Table has zero columns (impossible in practice) | `COALESCE(hash, '')` returns `''` | Treated as "never computed" |

---

## 9. Event Scheduler Design

### 9.1 Overview

Two custom events are created in the migration. They are the heartbeat of the entire system.

| Event | Interval | Procedure called | Purpose |
|---|---|---|---|
| `evt_discovery` | Every 5 minutes | `sync_audit_system()` | Discover new tables, remove dropped tables |
| `evt_integrity` | Every 5 seconds | `check_integrity()` | Verify infrastructure, react to state changes, self-heal |

### 9.2 Why these intervals

**Discovery Event — 5 minutes:**
New tables are typically created during migrations, which happen during deployment windows. A 5-minute lag between table creation and it appearing in `audit_controls` is acceptable. Administrators can trigger an on-demand sync via the Laravel API endpoint for immediate registration.

**Integrity Event — 5 seconds:**
This event must respond quickly to `audit_enabled` changes made by the admin in the React UI. A 5-second lag between an admin enabling auditing and the triggers going live is acceptable and honest — the UI should display `PREPARING` during this window. Do not set this lower than 3 seconds; it creates unnecessary database load on schemas with many tables.

### 9.3 Event creation SQL

```sql
SET GLOBAL event_scheduler = ON;

-- Discovery Event
DELIMITER //
CREATE EVENT IF NOT EXISTS evt_discovery
  ON SCHEDULE EVERY 5 MINUTE
  COMMENT 'Discovers new business tables and synchronises audit_controls'
  DO BEGIN
    CALL sync_audit_system();
  END //
DELIMITER ;

-- Integrity Event
DELIMITER //
CREATE EVENT IF NOT EXISTS evt_integrity
  ON SCHEDULE EVERY 5 SECOND
  COMMENT 'Verifies audit infrastructure and self-heals on mismatch'
  DO BEGIN
    CALL check_integrity();
  END //
DELIMITER ;
```

**Note for Laravel migrations:** PDO does not support `DELIMITER`. Each event must be created using `DB::unprepared()` as a separate statement without `DELIMITER` syntax. The procedure body is passed as a single string.

### 9.4 Event Scheduler health check flowchart

```mermaid
flowchart TD
    A["Laravel ConnectionEstablished\nevent fires"] --> B["SELECT @@global.event_scheduler"]
    B --> C{Status?}
    C -->|ON| D["No action — log at DEBUG level"]
    C -->|OFF| E["SET GLOBAL event_scheduler = ON"]
    E --> F{Success?}
    F -->|Yes| G["Log INFO: re-enabled event_scheduler"]
    F -->|No — permission denied| H["Log CRITICAL: event_scheduler is OFF\nAudit engine inactive"]
    H --> I["Notify administrator via\nconfigured alert channel"]
```

---

## 10. Advisory Locking Strategy

### Why advisory locks are needed

The Integrity Event runs every 5 seconds. If a `prepare_for_audit()` call takes longer than 5 seconds (e.g. on a very wide table with many columns), the next event cycle starts and calls `check_integrity()` again. Without locking, two `prepare_for_audit()` calls run concurrently on the same table, which can cause:

- Duplicate trigger creation (though `CREATE OR REPLACE` handles this)
- Race conditions on the `audit_controls` row updates
- Unnecessary repeated DDL work

MariaDB advisory locks (`GET_LOCK` / `RELEASE_LOCK`) solve this without requiring a separate locking table.

### Lock naming convention

```
Lock name: 'audit_prep_<table_name>'
Example:   'audit_prep_users'
           'audit_prep_orders'
```

The lock name is deterministic and scoped per table, so preparations for different tables can proceed concurrently.

### Acquisition and release flow

```mermaid
flowchart TD
    A["prepare_for_audit(table) called"] --> B["GET_LOCK('audit_prep_table', 0)"]
    B --> C{Lock acquired?}
    C -->|"Returns 1 (yes)"| D["Proceed with preparation"]
    C -->|"Returns 0 (no — already locked)"| E["Another event cycle is\nalready preparing this table"]
    E --> F["Exit cleanly — no error,\nno status change"]
    D --> G["... perform all DDL steps ..."]
    G --> H["RELEASE_LOCK('audit_prep_table')"]
    H --> I["Return normally"]

    subgraph Timeout["Timeout = 0 (non-blocking)"]
        B
    end
```

**Timeout is 0 (non-blocking).** The call returns immediately if the lock is not available. There is no waiting — the current event cycle simply skips this table, knowing that another cycle is already handling it.

### Lock release on failure

The `EXIT HANDLER FOR SQLEXCEPTION` in `prepare_for_audit()` must release the lock before recording the error state. Otherwise the lock is held for its full session lifetime, blocking all future preparation attempts until the connection closes.

```sql
DECLARE EXIT HANDLER FOR SQLEXCEPTION
BEGIN
  DO RELEASE_LOCK(CONCAT('audit_prep_', p_table_name));
  -- record error in audit_controls
  -- RESIGNAL
END;
```

---

## 11. Runtime Audit Flow

Once the system is in `READY` state, this is what happens on every mutation.

### Trigger execution flowchart

```mermaid
flowchart TD
    A["Application executes\nUPDATE users SET email = '...' WHERE id = 1"] --> B["MariaDB starts transaction"]
    B --> C["Business row is updated"]
    C --> D["users_au trigger fires\n(AFTER UPDATE, FOR EACH ROW)"]
    D --> E["SELECT audit_enabled\nFROM audit_controls\nWHERE table_name = 'users'"]
    E --> F{audit_enabled?}
    F -->|FALSE| G["Trigger exits immediately\nNo audit record written"]
    F -->|TRUE| H["Build audit record:\nrecord_id = NEW.id\naction = 'UPDATE'\ndb_user = USER()\napp_user_id = @audit_user_id\napp_username = @audit_username\nold_row_data = JSON_OBJECT(...OLD...)\nnew_row_data = JSON_OBJECT(...NEW...)"]
    H --> I["INSERT INTO audit_users\n(record_id, audit_action, db_user,\napp_user_id, app_username,\nold_row_data, new_row_data)"]
    I --> J["Trigger exits"]
    G --> J
    J --> K["Transaction commits\n(both UPDATE and INSERT commit atomically)"]
```

### Data captured per action type

| Field | INSERT | UPDATE | DELETE |
|---|---|---|---|
| `record_id` | `NEW.<pk>` | `NEW.<pk>` | `OLD.<pk>` |
| `audit_action` | `'INSERT'` | `'UPDATE'` | `'DELETE'` |
| `audit_timestamp` | auto | auto | auto |
| `db_user` | `USER()` | `USER()` | `USER()` |
| `app_user_id` | `@audit_user_id` | `@audit_user_id` | `@audit_user_id` |
| `app_username` | `@audit_username` | `@audit_username` | `@audit_username` |
| `old_row_data` | `NULL` | `JSON_OBJECT(OLD.*)` | `JSON_OBJECT(OLD.*)` |
| `new_row_data` | `JSON_OBJECT(NEW.*)` | `JSON_OBJECT(NEW.*)` | `NULL` |

### Transaction atomicity guarantee

```
BEGIN TRANSACTION
  ├── UPDATE users SET email = 'new@example.com' WHERE id = 1   ← business change
  └── INSERT INTO audit_users (...)                              ← trigger fires here

COMMIT  ← both changes commit together
```

If the `INSERT INTO audit_users` fails (e.g. the audit table was manually dropped), the entire transaction rolls back. The business change is not committed either. This is a deliberate strict guarantee — a failed audit is treated as a failed operation.

If you want the business operation to succeed even when auditing fails, the trigger body must wrap the INSERT in a condition that catches errors. This is a design choice for the implementation team — the strict model is recommended for compliance use cases.

---

## 12. Sequence Diagrams — All Workflows

### 12.1 New table discovery

```mermaid
sequenceDiagram
    participant Dev as Developer
    participant DB as MariaDB
    participant IS as information_schema
    participant AC as audit_controls
    participant DE as Discovery Event

    Dev->>DB: CREATE TABLE orders (id, total, created_at)
    DB->>IS: Table registered internally

    Note over DE: evt_discovery fires (every 5 min)
    DE->>DB: CALL sync_audit_system()
    DB->>IS: SELECT TABLE_NAME WHERE TABLE_SCHEMA = current
    IS-->>DB: ['orders', ...]
    DB->>AC: SELECT table_name FROM audit_controls
    AC-->>DB: (orders not found)
    DB->>AC: INSERT INTO audit_controls (table_name='orders', audit_enabled=FALSE, audit_status='DISCOVERED', schema_hash=..., ...)
    AC-->>DB: Row inserted

    Note over AC: orders is now registered.\nNo audit table. No triggers.\nauditing is OFF.
```

---

### 12.2 Administrator enables auditing

```mermaid
sequenceDiagram
    participant Admin as Admin (React UI)
    participant API as Laravel API
    participant AC as audit_controls
    participant IE as Integrity Event
    participant PFA as prepare_for_audit()

    Admin->>API: PATCH /api/audit/orders { audit_enabled: true }
    API->>AC: UPDATE audit_controls SET audit_enabled = TRUE WHERE table_name = 'orders'
    AC-->>API: OK
    API-->>Admin: 200 { audit_status: 'DISCOVERED' }

    Note over Admin: UI shows status: PREPARING\n(optimistic, before next event cycle)

    Note over IE: evt_integrity fires (within 5 sec)
    IE->>AC: SELECT * FROM audit_controls
    AC-->>IE: row: orders, audit_enabled=TRUE, audit_status='DISCOVERED'
    IE->>AC: UPDATE SET audit_status = 'PREPARING'
    IE->>PFA: CALL prepare_for_audit('orders')

    PFA->>DB: GET_LOCK('audit_prep_orders', 0) → 1
    PFA->>DB: CREATE TABLE IF NOT EXISTS audit_orders (...)
    PFA->>DB: CREATE OR REPLACE TRIGGER orders_ai ...
    PFA->>DB: CREATE OR REPLACE TRIGGER orders_au ...
    PFA->>DB: CREATE OR REPLACE TRIGGER orders_ad ...
    PFA->>AC: UPDATE SET audit_status='READY', triggers_created=TRUE, audit_table_created=TRUE, schema_hash=..., last_prepared_at=NOW()
    PFA->>DB: RELEASE_LOCK('audit_prep_orders')

    Note over AC: orders is now READY.\nTriggers live. Auditing active.

    Admin->>API: GET /api/audit/orders
    API->>AC: SELECT audit_status WHERE table_name = 'orders'
    AC-->>API: READY
    API-->>Admin: { audit_status: 'READY' }
```

---

### 12.3 Runtime INSERT audit

```mermaid
sequenceDiagram
    participant App as Laravel App
    participant MW as AuditMiddleware
    participant DB as MariaDB
    participant BT as orders table
    participant TR as orders_ai trigger
    participant AT as audit_orders table

    App->>MW: HTTP request (user authenticated)
    MW->>DB: SET @audit_user_id = 42, @audit_username = 'John Doe'

    App->>DB: INSERT INTO orders (total, created_at) VALUES (299.99, NOW())
    DB->>BT: Row inserted
    BT->>TR: AFTER INSERT trigger fires
    TR->>DB: SELECT audit_enabled FROM audit_controls WHERE table_name = 'orders'
    DB-->>TR: TRUE
    TR->>AT: INSERT INTO audit_orders (record_id, audit_action, db_user, app_user_id, app_username, old_row_data, new_row_data) VALUES (1, 'INSERT', 'laravel@localhost', 42, 'John Doe', NULL, '{"id":1,"total":299.99,...}')
    AT-->>TR: OK
    TR-->>DB: Trigger complete
    DB-->>App: INSERT complete — both rows committed
```

---

### 12.4 Schema change detection and rebuild

```mermaid
sequenceDiagram
    participant Dev as Developer
    participant DB as MariaDB
    participant IE as Integrity Event
    participant AC as audit_controls
    participant PFA as prepare_for_audit()

    Dev->>DB: ALTER TABLE orders ADD COLUMN coupon_code VARCHAR(50)

    Note over IE: evt_integrity fires (within 5 sec)
    IE->>AC: SELECT schema_hash WHERE table_name = 'orders'
    AC-->>IE: 'abc123...' (old hash)
    IE->>DB: calculate_schema_hash('orders')
    DB-->>IE: 'def456...' (new hash — different!)

    IE->>AC: UPDATE SET audit_status = 'REBUILD_REQUIRED'
    IE->>PFA: CALL prepare_for_audit('orders')

    PFA->>DB: GET_LOCK('audit_prep_orders', 0) → 1
    Note over PFA: Schema hash mismatch detected inside prepare_for_audit()
    PFA->>DB: DROP TRIGGER IF EXISTS orders_ai
    PFA->>DB: DROP TRIGGER IF EXISTS orders_au
    PFA->>DB: DROP TRIGGER IF EXISTS orders_ad
    PFA->>AC: UPDATE SET triggers_created = FALSE

    Note over PFA: Regenerate triggers with new column set (includes coupon_code)
    PFA->>DB: CREATE OR REPLACE TRIGGER orders_ai (with coupon_code in JSON_OBJECT)
    PFA->>DB: CREATE OR REPLACE TRIGGER orders_au (with coupon_code in JSON_OBJECT)
    PFA->>DB: CREATE OR REPLACE TRIGGER orders_ad (with coupon_code in JSON_OBJECT)

    PFA->>AC: UPDATE SET audit_status='READY', schema_hash='def456...', triggers_created=TRUE, last_prepared_at=NOW()
    PFA->>DB: RELEASE_LOCK('audit_prep_orders')

    Note over DB: Triggers now capture coupon_code in audit records
```

---

### 12.5 Audit table manually dropped — self-heal

```mermaid
sequenceDiagram
    participant DBA as DBA (mistake)
    participant DB as MariaDB
    participant IE as Integrity Event
    participant AC as audit_controls
    participant PFA as prepare_for_audit()

    DBA->>DB: DROP TABLE audit_orders

    Note over IE: evt_integrity fires (within 5 sec)
    IE->>DB: SHOW TABLES LIKE 'audit_orders'
    DB-->>IE: (empty — table does not exist)
    IE->>AC: UPDATE SET audit_table_created = FALSE, audit_status = 'PREPARING'
    IE->>PFA: CALL prepare_for_audit('orders')

    PFA->>DB: CREATE TABLE IF NOT EXISTS audit_orders (...)
    Note over PFA: audit_table_created was FALSE, so table is recreated
    PFA->>AC: UPDATE SET audit_table_created = TRUE
    Note over PFA: triggers_created was TRUE, schema hash matches — no trigger rebuild needed
    PFA->>AC: UPDATE SET audit_status = 'READY', last_prepared_at = NOW()

    Note over DB: audit_orders recreated.\nAudit records resume.\nHistorical records prior to drop are gone — unrecoverable.
```

---

### 12.6 Business table dropped

```mermaid
sequenceDiagram
    participant Dev as Developer
    participant DB as MariaDB
    participant DE as Discovery Event
    participant AC as audit_controls
    participant IE as Integrity Event

    Dev->>DB: DROP TABLE orders
    Note over DB: MariaDB automatically drops triggers on orders.\naudit_orders is untouched (separate table).

    Note over DE: evt_discovery fires (within 5 min)
    DE->>DB: CALL sync_audit_system()
    DB->>DB: SELECT TABLE_NAME FROM information_schema.TABLES
    Note over DB: 'orders' is not in the list
    DE->>AC: DELETE FROM audit_controls WHERE table_name = 'orders'
    AC-->>DE: Row deleted

    Note over AC: audit_orders still exists.\nHistorical records preserved.\nAdministrator decides what to do with audit_orders.
```

---

### 12.7 Event Scheduler goes offline (DB restart)

```mermaid
sequenceDiagram
    participant Laravel as Laravel App
    participant MW as AppServiceProvider
    participant DB as MariaDB (restarted)
    participant Pool as Connection Pool

    DB->>DB: Restarts — event_scheduler = OFF (if not in my.cnf)

    Laravel->>Pool: Request arrives — pool detects connection is dead
    Pool->>DB: Establish new connection
    DB-->>Pool: Connection established
    Pool->>MW: ConnectionEstablished event fires

    MW->>DB: SELECT @@global.event_scheduler
    DB-->>MW: 'OFF'
    MW->>DB: SET GLOBAL event_scheduler = ON
    DB-->>MW: OK
    MW->>MW: Log INFO: event_scheduler re-enabled after reconnect

    Note over DB: evt_discovery and evt_integrity resume automatically.\nNo audit records were lost — triggers were idle, not broken.
```

---

### 12.8 Concurrent Integrity Event cycles

```mermaid
sequenceDiagram
    participant IE1 as Integrity Event (cycle N)
    participant IE2 as Integrity Event (cycle N+1, overlap)
    participant DB as MariaDB
    participant AC as audit_controls

    Note over IE1: Started preparing 'orders' — slow DDL
    IE1->>DB: GET_LOCK('audit_prep_orders', 0) → 1
    IE1->>DB: CREATE TABLE IF NOT EXISTS audit_orders ...

    Note over IE2: New event cycle starts before IE1 finishes
    IE2->>AC: SELECT * FROM audit_controls
    AC-->>IE2: orders, audit_status = PREPARING
    IE2->>DB: CALL prepare_for_audit('orders')
    IE2->>DB: GET_LOCK('audit_prep_orders', 0) → 0 (already locked!)
    IE2-->>DB: Exit cleanly — skipping orders this cycle

    Note over IE1: IE1 continues and finishes
    IE1->>DB: CREATE OR REPLACE TRIGGER orders_ai ...
    IE1->>AC: UPDATE SET audit_status = 'READY' ...
    IE1->>DB: RELEASE_LOCK('audit_prep_orders')

    Note over IE2: Next cycle of IE2 will find orders = READY, nothing to do
```

---

## 13. Failure Recovery

### 13.1 Failure detection

`prepare_for_audit()` uses a `DECLARE EXIT HANDLER FOR SQLEXCEPTION`. Any SQL error during table creation, trigger creation, or metadata update causes the handler to fire.

```mermaid
flowchart TD
    A["prepare_for_audit() begins"] --> B["SQLEXCEPTION handler declared"]
    B --> C["DDL operations run"]
    C --> D{Error?}
    D -->|No| E["Complete successfully\nSet audit_status = READY\nretry_count = 0"]
    D -->|Yes| F["EXIT HANDLER fires"]
    F --> G["RELEASE_LOCK (must happen first)"]
    G --> H["GET DIAGNOSTICS\nv_error_msg = MESSAGE_TEXT"]
    H --> I["UPDATE audit_controls SET\naudit_status = 'FAILED'\nretry_count = retry_count + 1\nlast_error = v_error_msg\nlast_error_at = NOW()"]
    I --> J["RESIGNAL — re-raise the error\nso MariaDB error log also captures it"]
```

### 13.2 Retry strategy

The Integrity Event retries `FAILED` tables with a progressively increasing cooldown.

```
cooldown_seconds = MIN(retry_count × 30, 300)
```

| `retry_count` | Cooldown before next attempt |
|---|---|
| 1 | 30 seconds |
| 2 | 60 seconds |
| 3 | 90 seconds |
| 5 | 150 seconds |
| 10+ | 300 seconds (5 minutes — maximum) |

The system never gives up. It keeps retrying indefinitely. Once an administrator resolves the underlying issue (e.g. insufficient permissions, disk space), the next retry will succeed and `retry_count` will reset to 0.

### 13.3 Common failure causes and resolutions

| Error | Root cause | Resolution |
|---|---|---|
| `Table 'audit_orders' already exists` | Should not happen — `CREATE TABLE IF NOT EXISTS` is used. If it does, data type mismatch between existing and expected schema. | Inspect `audit_orders` manually. Drop if safe, or align schema. |
| `Trigger already exists` | Should not happen — `CREATE OR REPLACE TRIGGER` is used. | Check for triggers with non-standard names. |
| `Access denied for user 'laravel'@...` | DB user lacks `CREATE`, `TRIGGER`, or `SUPER` privilege | Grant required privileges |
| `Table 'information_schema.COLUMNS' doesn't exist` | Incorrect `TABLE_SCHEMA` filter | Verify `DATABASE()` returns the expected schema |
| `Can't create table — max row size exceeded` | Business table has very many columns | Consider reducing columns or using TEXT fields |
| `SQLSTATE: 70100 — Query execution interrupted` | Event Scheduler killed the query (timeout) | Increase `event_scheduler` timeout or investigate slow DDL |

---

## 14. Concurrency Model

### 14.1 What can run concurrently

| Operation A | Operation B | Safe to run concurrently? | Why |
|---|---|---|---|
| `prepare_for_audit(orders)` | `prepare_for_audit(users)` | Yes | Different advisory locks |
| `prepare_for_audit(orders)` | `prepare_for_audit(orders)` | Yes | Second call blocked by advisory lock, exits cleanly |
| `check_integrity()` | `check_integrity()` | Yes (mostly) | Reads are safe; per-table locks prevent double preparation |
| User INSERT into `orders` | `prepare_for_audit(orders)` | Yes | Triggers and DDL do not conflict in MariaDB (DDL is transactional per-object) |
| `sync_audit_system()` | `check_integrity()` | Yes | They write different conditions; INSERT vs UPDATE on `audit_controls` |
| User INSERT | User INSERT (different rows) | Yes | Standard InnoDB row locking |

### 14.2 The PREPARING window race

**Scenario:** Admin enables auditing at 10:00:00. The Integrity Event picks it up at 10:00:04. A user performs an INSERT at 10:00:02 (before the trigger exists).

```
10:00:00  Admin: audit_enabled = TRUE
10:00:01  User INSERT (no trigger yet — not captured)
10:00:02  User INSERT (no trigger yet — not captured)
10:00:03  User INSERT (no trigger yet — not captured)
10:00:04  Integrity Event: prepare_for_audit() → triggers created
10:00:05  User INSERT (trigger fires — captured)
```

**The 3-second window is unaudited.** This is inherent to the asynchronous preparation model.

### 14.3 Eliminating the PREPARING window (Option B)

If strict "no missed records" is required, the Laravel endpoint that writes `audit_enabled = TRUE` should also call `prepare_for_audit()` synchronously:

```php
// AuditController.php

public function enable(Request $request, string $table): JsonResponse
{
    DB::transaction(function () use ($table) {
        DB::table('audit_controls')
            ->where('table_name', $table)
            ->update(['audit_enabled' => true]);
    });

    // Synchronous preparation — blocks until READY
    DB::statement('CALL prepare_for_audit(?)', [$table]);

    $status = DB::table('audit_controls')
        ->where('table_name', $table)
        ->value('audit_status');

    return response()->json(['audit_status' => $status]);
}
```

The API response is not returned until `audit_status = READY`. The Integrity Event then becomes a pure self-healing mechanism rather than the primary activator.

**Recommendation:** Use Option B for any system with compliance requirements (financial, healthcare, legal). Use Option A (fully async) for internal tools where the window is an acceptable trade-off for simpler code.

---

## 15. Laravel Integration

### 15.1 Project structure

```
app/
├── Http/
│   ├── Controllers/
│   │   └── AuditController.php
│   └── Middleware/
│       └── SetAuditSessionVariables.php
├── Providers/
│   └── AppServiceProvider.php
└── Console/
    └── Commands/
        └── SyncAuditSystem.php

database/
└── migrations/
    └── XXXX_XX_XX_create_audit_system.php
```

---

### 15.2 AppServiceProvider — Event Scheduler health check

```php
// app/Providers/AppServiceProvider.php

public function boot(): void
{
    Event::listen(ConnectionEstablished::class, function () {
        try {
            $result = DB::selectOne("SELECT @@global.event_scheduler AS status");

            if ($result && strtoupper($result->status) !== 'ON') {
                DB::statement('SET GLOBAL event_scheduler = ON');
                Log::info('[AuditEngine] event_scheduler was OFF — re-enabled on connection establishment.');
            }
        } catch (QueryException $e) {
            // Insufficient privilege — my.cnf should cover this case
            Log::critical('[AuditEngine] Cannot enable event_scheduler: ' . $e->getMessage());
        }
    });
}
```

**Fires on:** initial connection, reconnection after failure, each new connection slot in the pool.
**Cost:** one `SELECT` per connection establishment — microseconds, negligible.

---

### 15.3 Middleware — Application user session variables

```php
// app/Http/Middleware/SetAuditSessionVariables.php

public function handle(Request $request, Closure $next): Response
{
    $userId   = Auth::id() ?? 0;
    $username = Auth::user()?->name ?? 'system';

    // These session variables are read by all triggers on this connection
    DB::statement(
        'SET @audit_user_id = ?, @audit_username = ?',
        [$userId, $username]
    );

    return $next($request);
}
```

**Register in `bootstrap/app.php` or `Kernel.php`:**
```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->append(SetAuditSessionVariables::class);
})
```

**Why middleware and not `AppServiceProvider::boot()`:**
With connection pooling, a reused connection carries session variables from the previous request. The middleware ensures variables are refreshed for every incoming HTTP request, regardless of which pool connection is assigned.

---

### 15.4 Migration file

```php
// database/migrations/XXXX_create_audit_system.php

public function up(): void
{
    // 1. audit_controls table
    DB::statement("
        CREATE TABLE IF NOT EXISTS audit_controls (
            table_name           VARCHAR(64)   NOT NULL,
            audit_enabled        TINYINT(1)    NOT NULL DEFAULT 0,
            audit_status         ENUM('DISCOVERED','PREPARING','READY','DISABLED','REBUILD_REQUIRED','FAILED')
                                               NOT NULL DEFAULT 'DISCOVERED',
            audit_table_created  TINYINT(1)    NOT NULL DEFAULT 0,
            triggers_created     TINYINT(1)    NOT NULL DEFAULT 0,
            number_of_columns    INT           NOT NULL DEFAULT 0,
            schema_hash          VARCHAR(32)       NULL DEFAULT NULL,
            retry_count          INT           NOT NULL DEFAULT 0,
            last_error           TEXT              NULL DEFAULT NULL,
            last_error_at        TIMESTAMP         NULL DEFAULT NULL,
            last_prepared_at     TIMESTAMP         NULL DEFAULT NULL,
            last_integrity_check TIMESTAMP         NULL DEFAULT NULL,
            created_at           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (table_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // 2. Stored procedures (each as a separate DB::unprepared() call)
    DB::unprepared("
        CREATE PROCEDURE IF NOT EXISTS calculate_schema_hash(IN p_table VARCHAR(64))
        BEGIN
            -- ... (full body)
        END
    ");

    DB::unprepared("
        CREATE PROCEDURE IF NOT EXISTS sync_audit_system()
        BEGIN
            -- ... (full body)
        END
    ");

    DB::unprepared("
        CREATE PROCEDURE IF NOT EXISTS create_audit_table(IN p_table VARCHAR(64))
        BEGIN
            -- ... (full body)
        END
    ");

    DB::unprepared("
        CREATE PROCEDURE IF NOT EXISTS drop_business_triggers(IN p_table VARCHAR(64))
        BEGIN
            -- ... (full body)
        END
    ");

    DB::unprepared("
        CREATE PROCEDURE IF NOT EXISTS create_business_triggers(IN p_table VARCHAR(64))
        BEGIN
            -- ... (full body)
        END
    ");

    DB::unprepared("
        CREATE PROCEDURE IF NOT EXISTS prepare_for_audit(IN p_table VARCHAR(64))
        BEGIN
            -- ... (full body)
        END
    ");

    DB::unprepared("
        CREATE PROCEDURE IF NOT EXISTS check_integrity()
        BEGIN
            -- ... (full body)
        END
    ");

    // 3. Events (enable scheduler first)
    DB::statement('SET GLOBAL event_scheduler = ON');

    DB::unprepared("
        CREATE EVENT IF NOT EXISTS evt_discovery
        ON SCHEDULE EVERY 5 MINUTE
        COMMENT 'Discovers new business tables and synchronises audit_controls'
        DO BEGIN
            CALL sync_audit_system();
        END
    ");

    DB::unprepared("
        CREATE EVENT IF NOT EXISTS evt_integrity
        ON SCHEDULE EVERY 5 SECOND
        COMMENT 'Verifies audit infrastructure and self-heals on mismatch'
        DO BEGIN
            CALL check_integrity();
        END
    ");

    // 4. Run initial sync immediately
    DB::statement('CALL sync_audit_system()');
}

public function down(): void
{
    DB::unprepared('DROP EVENT IF EXISTS evt_integrity');
    DB::unprepared('DROP EVENT IF EXISTS evt_discovery');
    DB::unprepared('DROP PROCEDURE IF EXISTS check_integrity');
    DB::unprepared('DROP PROCEDURE IF EXISTS prepare_for_audit');
    DB::unprepared('DROP PROCEDURE IF EXISTS create_business_triggers');
    DB::unprepared('DROP PROCEDURE IF EXISTS drop_business_triggers');
    DB::unprepared('DROP PROCEDURE IF EXISTS create_audit_table');
    DB::unprepared('DROP PROCEDURE IF EXISTS sync_audit_system');
    DB::unprepared('DROP PROCEDURE IF EXISTS calculate_schema_hash');
    DB::statement('DROP TABLE IF EXISTS audit_controls');
}
```

---

### 15.5 API endpoints

| Method | URI | Description | Who calls it |
|---|---|---|---|
| `GET` | `/api/audit` | List all entries in `audit_controls` | React UI |
| `PATCH` | `/api/audit/{table}` | Update `audit_enabled` for a table | React UI |
| `GET` | `/api/audit/{table}/status` | Poll `audit_status` for a specific table | React UI (during PREPARING) |
| `POST` | `/api/audit/sync` | Trigger `sync_audit_system()` on demand | React UI, CI/CD pipeline |
| `GET` | `/api/audit/{table}/history` | Query `audit_<table>` records | React UI (if audit viewer is built) |

---

### 15.6 Artisan command

```php
// app/Console/Commands/SyncAuditSystem.php

class SyncAuditSystem extends Command
{
    protected $signature   = 'audit:sync';
    protected $description = 'Synchronise audit_controls with the current database schema';

    public function handle(): void
    {
        DB::statement('CALL sync_audit_system()');
        $this->info('Audit system synchronised.');
    }
}
```

**Typical usage in deployment pipeline:**
```bash
php artisan migrate
php artisan audit:sync
```

---

## 16. React Frontend Contract

### 16.1 What React is allowed to do

React interacts with exactly one database column: `audit_enabled`. Everything else is read-only from the frontend's perspective. React never creates database objects. React never calls procedures directly.

### 16.2 Audit status display

The frontend should interpret `audit_status` and display a human-readable state:

| `audit_status` | Display label | UI colour | User action available |
|---|---|---|---|
| `DISCOVERED` | Not configured | Gray | Enable |
| `PREPARING` | Preparing… | Amber (spinner) | None (poll for change) |
| `READY` | Active | Green | Disable |
| `DISABLED` | Paused | Gray | Enable |
| `REBUILD_REQUIRED` | Rebuilding… | Amber (spinner) | None (poll for change) |
| `FAILED` | Failed | Red | View error, retry |

### 16.3 Polling during PREPARING

When an admin enables auditing, the UI should poll `GET /api/audit/{table}/status` every 2 seconds until `audit_status` transitions to `READY`. Stop polling after 60 seconds and display a timeout warning if `READY` has not been reached.

### 16.4 PREPARING window UX consideration

If using the async model (Option A), display a clear message during the `PREPARING` window:

> "Audit infrastructure is being prepared. Operations on this table during this window will not be audited."

If using the sync model (Option B), the API does not return until `READY` — no polling needed, no warning needed.

---

## 17. Example Scenarios — End to End

### Scenario 1: New table in a greenfield deployment

```
1. Developer runs: php artisan migrate
   → audit_controls table created
   → All procedures created
   → Both events created and running
   → sync_audit_system() called immediately — finds no tables yet

2. Developer runs migration that creates: CREATE TABLE products (...)

3. (Within 5 minutes) evt_discovery fires:
   → Finds 'products' in information_schema
   → Inserts row: audit_controls { table_name='products', audit_enabled=FALSE, audit_status='DISCOVERED' }

4. Admin opens React UI:
   → Sees products with status DISCOVERED

5. Admin toggles Enable for products:
   → PATCH /api/audit/products { audit_enabled: true }
   → DB: UPDATE audit_controls SET audit_enabled = TRUE

6. (Within 5 seconds) evt_integrity fires:
   → Sees products: audit_enabled=TRUE, audit_status=DISCOVERED
   → Calls prepare_for_audit('products')
   → Creates audit_products table
   → Creates products_ai, products_au, products_ad triggers
   → Sets audit_status = READY

7. User creates a product via the application:
   → INSERT INTO products (name, price) VALUES ('Widget', 9.99)
   → products_ai trigger fires
   → INSERT INTO audit_products: record_id=1, action=INSERT, new_row_data={'id':1,'name':'Widget','price':9.99}
   → Both commit atomically

8. Developer runs audit:sync after adding a new migration:
   → php artisan audit:sync
   → New tables discovered immediately without waiting for evt_discovery
```

---

### Scenario 2: Schema change in production

```
1. products table is READY, auditing active

2. Developer releases new migration:
   ALTER TABLE products ADD COLUMN sku VARCHAR(50)

3. (Within 5 seconds) evt_integrity fires:
   → Computes schema hash for products → 'new_hash'
   → Compares with stored hash → mismatch
   → Sets audit_status = REBUILD_REQUIRED
   → Calls prepare_for_audit('products')
   → Drops products_ai, products_au, products_ad
   → Regenerates triggers — now include 'sku' in JSON_OBJECT(...)
   → Sets audit_status = READY, schema_hash = 'new_hash'

4. All subsequent audit records include 'sku' in new_row_data
   Historical records before the migration naturally do not have 'sku' — this is expected
```

---

### Scenario 3: preparation failure and recovery

```
1. Admin enables auditing for a table with 200 columns
   → prepare_for_audit() runs
   → CREATE TABLE IF NOT EXISTS audit_bigtable succeeds
   → CREATE OR REPLACE TRIGGER bigtable_ai fails: "Prepared statement too long"
   → EXIT HANDLER fires:
     → RELEASE_LOCK
     → UPDATE audit_controls SET audit_status='FAILED', retry_count=1, last_error='Prepared statement too long'

2. evt_integrity fires every 5 seconds
   → Sees bigtable: audit_status=FAILED, retry_count=1, last_error_at=(30 seconds ago)
   → cooldown = 1 × 30 = 30 seconds — threshold met
   → Retries prepare_for_audit('bigtable')
   → Fails again: retry_count = 2

3. Administrator inspects React UI:
   → Sees bigtable with status FAILED, error 'Prepared statement too long', retry_count=2

4. Administrator increases max_allowed_packet in MariaDB config and restarts

5. evt_integrity fires:
   → Retries prepare_for_audit('bigtable')
   → Succeeds
   → audit_status = READY, retry_count = 0
```

---

## 18. Edge Cases

### 18.1 Table with no primary key

If a business table has no primary key, `record_id` cannot be populated meaningfully. The trigger generation procedure should:

1. Detect the absence of a `PRIMARY` constraint in `information_schema.KEY_COLUMN_USAGE`.
2. Use `NULL` for `record_id` — the audit record is still written.
3. Log a warning in `audit_controls.last_error`: "Table has no primary key — record_id will be NULL."
4. Do not fail — continue to `READY`. A warning state could be added to `audit_status` (`READY_NO_PK`) if you want to surface this in the UI.

---

### 18.2 Table renamed

MariaDB's `RENAME TABLE orders TO purchase_orders` is treated as two separate events from the audit system's perspective:

- `orders` disappears from `information_schema` → Discovery Event removes it from `audit_controls`
- `purchase_orders` appears → Discovery Event registers it as new, `audit_status = DISCOVERED`
- The old `audit_orders` table is retained as an orphan (historical records preserved)
- `audit_purchase_orders` is created fresh when the admin enables auditing on the renamed table

This is the correct behaviour — a rename is a new business entity from the audit trail's perspective.

---

### 18.3 Two event scheduler cycles in extreme overlap

If the server is under very heavy load and event execution is delayed, two `check_integrity()` calls may overlap for an extended period. Advisory locks on `prepare_for_audit()` ensure this is safe. The only risk is if `check_integrity()` itself is not protected — consider adding an advisory lock around the entire `check_integrity()` body:

```sql
IF GET_LOCK('audit_integrity_check', 0) = 0 THEN
  LEAVE check_integrity;  -- Another cycle is running, skip
END IF;

-- ... full body ...

DO RELEASE_LOCK('audit_integrity_check');
```

---

### 18.4 Trigger on a table that is being altered

If `ALTER TABLE orders ADD COLUMN sku` runs while a trigger on `orders` is in the middle of firing, MariaDB handles this safely via its internal DDL lock. The `ALTER TABLE` will wait for any in-flight trigger to complete before acquiring the DDL lock. Existing triggers are not broken mid-execution.

---

### 18.5 `@audit_user_id` session variable not set

If a connection to the database is made outside of Laravel (e.g. a direct MariaDB shell, a cron job that does not go through the middleware), `@audit_user_id` and `@audit_username` will be `NULL`. The trigger handles this gracefully — `NULL` values are stored in `app_user_id` and `app_username`. The audit record is still written. The absence of application user data is a diagnostic clue that the operation was performed outside the normal request lifecycle.

---

### 18.6 `audit_controls` row is manually deleted

If someone deletes a row from `audit_controls` for a table that is in `READY` state:

- The triggers on the business table still exist
- The triggers query `audit_controls` on every mutation
- `SELECT audit_enabled FROM audit_controls WHERE table_name = 'orders'` returns no rows
- The trigger interprets this as `NULL`, which is not equal to `1` — auditing is skipped
- The next Discovery Event cycle will re-insert the row with `audit_enabled = FALSE, audit_status = DISCOVERED`
- The triggers remain but are effectively disabled until an admin re-enables

---

## 19. Performance Analysis

### 19.1 Event overhead

| Event | Execution path | Typical duration | CPU impact |
|---|---|---|---|
| `evt_discovery` (no new tables) | Subquery on `information_schema.TABLES` → empty insert → empty delete | < 5ms | Negligible |
| `evt_discovery` (new table found) | Same + 1 INSERT into `audit_controls` | < 10ms | Negligible |
| `evt_integrity` (all tables READY, no changes) | Cursor over N rows, hash check only | 1–10ms per 10 tables | Negligible |
| `evt_integrity` (schema change detected) | Cursor + DROP 3 triggers + CREATE 3 triggers | 50–500ms | Moderate, brief |
| `evt_integrity` (audit table missing) | Cursor + CREATE TABLE | 10–100ms | Low, brief |

### 19.2 Trigger overhead

Each trigger performs one `SELECT` from `audit_controls` before deciding whether to write. This is the only overhead added to every business transaction.

| Operation | Overhead |
|---|---|
| `SELECT audit_enabled` (with PK lookup on `table_name`) | < 0.5ms — PK index, single row |
| `INSERT INTO audit_<table>` (when auditing is ON) | 1–5ms — single INSERT with JSON serialisation |
| Total overhead when auditing OFF | < 0.5ms per transaction |
| Total overhead when auditing ON | 1–5ms per transaction |

**Recommendation:** If `audit_enabled = FALSE` is the expected state for the majority of tables, the trigger cost is essentially the single indexed `SELECT`. This is acceptable even at high transaction volumes.

### 19.3 Schema hash computation

| Table size | `calculate_schema_hash()` duration |
|---|---|
| 5 columns | < 1ms |
| 20 columns | < 2ms |
| 50 columns | < 3ms |
| 100 columns | < 5ms |

This query runs once per table per `evt_integrity` cycle when the table is in `READY` state.

### 19.4 Time complexity summary

| Procedure | Complexity | Dominant operation |
|---|---|---|
| `sync_audit_system()` | O(T) where T = table count | `information_schema` scan |
| `check_integrity()` | O(T × H) where H = hash cost | Per-table hash computation |
| `prepare_for_audit()` | O(C) where C = column count | `GROUP_CONCAT` over columns |
| Trigger (runtime) | O(1) | Single PK lookup + INSERT |

---

## 20. Future Extensibility

### 20.1 Audit record retention and archival

As `audit_<table>` tables grow, retention becomes important. Future enhancement options:

**Partitioning by month:**
```sql
-- Add to create_audit_table() for large tables:
ALTER TABLE audit_orders PARTITION BY RANGE (MONTH(audit_timestamp)) (
    PARTITION p01 VALUES LESS THAN (2),
    PARTITION p02 VALUES LESS THAN (3),
    ...
    PARTITION p12 VALUES LESS THAN (13)
);
```

**Archival event:**
```sql
CREATE EVENT evt_audit_archive
ON SCHEDULE EVERY 1 DAY
DO BEGIN
    -- Move records older than 90 days to audit_archive_<table>
    -- Or delete if retention policy allows
END;
```

**Add to `audit_controls`:**
```sql
ALTER TABLE audit_controls
    ADD COLUMN retention_days INT NOT NULL DEFAULT 365,
    ADD COLUMN archive_enabled TINYINT(1) NOT NULL DEFAULT 0;
```

---

### 20.2 Column-level audit filtering

Currently, all columns are captured. A future enhancement could allow per-table column exclusions (e.g. exclude `password_hash`, `api_token`):

```sql
-- New table:
CREATE TABLE audit_column_exclusions (
    table_name  VARCHAR(64) NOT NULL,
    column_name VARCHAR(64) NOT NULL,
    PRIMARY KEY (table_name, column_name)
);
```

The `build_json_new_expression()` procedure would then filter out excluded columns when building the `JSON_OBJECT(...)` expression.

---

### 20.3 Per-action audit control

Currently, auditing is all-or-nothing per table. A future enhancement could allow enabling only specific actions:

```sql
ALTER TABLE audit_controls
    ADD COLUMN audit_insert TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN audit_update TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN audit_delete TINYINT(1) NOT NULL DEFAULT 1;
```

Each trigger would check its corresponding flag instead of the shared `audit_enabled`.

---

### 20.4 Application-level audit viewer

The `record_id` field in every audit table enables efficient per-record history retrieval:

```sql
SELECT audit_action, audit_timestamp, app_username, old_row_data, new_row_data
FROM audit_orders
WHERE record_id = 42
ORDER BY audit_timestamp ASC;
```

This can power a "History" modal in the React UI for any audited record without full-table scans.

---

### 20.5 Soft-delete tracking

If business tables use soft deletes (`deleted_at` column), the current `UPDATE` trigger captures the soft-delete automatically in `new_row_data`. No special handling is needed. However, a dedicated `audit_action = 'SOFT_DELETE'` could be surfaced by checking whether `deleted_at` changed from `NULL` to a non-null value inside the trigger body.

---

### 20.6 Multi-schema support

The current design assumes a single database schema (`DATABASE()`). To support multiple schemas, `audit_controls` would need a `schema_name` column added to the primary key, and all `information_schema` queries would need to parameterise the schema name.

---

## 21. Implementation Checklist

Use this checklist to verify that every component has been correctly implemented before considering the system production-ready.

### Database layer
- [ ] `audit_controls` table created with all columns and correct types
- [ ] `calculate_schema_hash()` function tested against known table structures
- [ ] `sync_audit_system()` correctly ignores `audit_`, `migrations`, `failed_jobs` tables
- [ ] `sync_audit_system()` is idempotent (run twice → same result)
- [ ] `create_audit_table()` uses `CREATE TABLE IF NOT EXISTS`
- [ ] `create_business_triggers()` generates correct `JSON_OBJECT(NEW.*, ...)` expressions
- [ ] `create_business_triggers()` uses `CREATE OR REPLACE TRIGGER`
- [ ] `drop_business_triggers()` uses `DROP TRIGGER IF EXISTS`
- [ ] `prepare_for_audit()` acquires advisory lock with timeout 0
- [ ] `prepare_for_audit()` releases advisory lock in the SQLEXCEPTION handler
- [ ] `prepare_for_audit()` correctly handles partial state (one flag true, one false)
- [ ] `check_integrity()` handles all 9 cases in the pseudocode
- [ ] `check_integrity()` implements retry cooldown correctly
- [ ] `evt_discovery` running every 5 minutes — verified via `SHOW EVENTS`
- [ ] `evt_integrity` running every 5 seconds — verified via `SHOW EVENTS`
- [ ] Advisory lock released in all code paths (success and failure)

### Trigger verification
- [ ] `table_ai` captures `NULL` for `old_row_data`
- [ ] `table_ad` captures `NULL` for `new_row_data`
- [ ] `table_au` captures both `OLD.*` and `NEW.*` correctly
- [ ] All triggers check `audit_enabled` before writing
- [ ] All triggers populate `@audit_user_id` and `@audit_username` session variables
- [ ] All triggers use `AFTER` (not `BEFORE`) to avoid interfering with business logic
- [ ] `record_id` is correctly populated from the primary key column

### Laravel layer
- [ ] `ConnectionEstablished` listener set up in `AppServiceProvider`
- [ ] `SetAuditSessionVariables` middleware registered for all API routes
- [ ] Middleware sets both `@audit_user_id` and `@audit_username` on every request
- [ ] Migration uses `DB::unprepared()` for all procedure and event creation (no `DELIMITER`)
- [ ] Migration `down()` drops all objects in reverse dependency order
- [ ] `audit:sync` Artisan command works correctly
- [ ] API endpoints correctly restrict which `audit_controls` columns can be written

### Frontend
- [ ] React UI reads `audit_status` and displays the correct label and colour
- [ ] React UI polls for status change during `PREPARING`
- [ ] React UI only writes `audit_enabled` — never other columns
- [ ] React UI displays `retry_count`, `last_error`, `last_error_at` for `FAILED` tables

### Operational
- [ ] `event_scheduler = ON` set in `my.cnf` as primary mechanism
- [ ] Laravel DB user has `SYSTEM_VARIABLES_ADMIN` or `SUPER` privilege
- [ ] Laravel DB user has `CREATE`, `ALTER`, `TRIGGER`, `CREATE ROUTINE`, `ALTER ROUTINE`, `EVENT` privileges
- [ ] DB restart tested — event_scheduler re-enables automatically
- [ ] Connection pool exhaustion tested — health check runs on each reconnect
- [ ] Schema change tested end-to-end (ALTER TABLE → detect → rebuild → resume)
- [ ] Audit table manual drop tested — self-heal verified
- [ ] Trigger manual drop tested — self-heal verified
- [ ] FAILED state with retry cooldown tested
- [ ] Concurrent Integrity Event cycles tested (advisory lock verified)

---

*End of document — v2.0*
