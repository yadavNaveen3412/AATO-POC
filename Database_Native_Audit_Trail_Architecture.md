# Database-Native Automated Audit Trail Architecture

## Part 1 — Complete Workflow

### 1. Goals
- Database owns the audit engine.
- Application performs only business operations.
- No application orchestration for audit creation.
- Runtime auditing is synchronous (triggers).
- Infrastructure management is asynchronous (MariaDB Events).

---

### 2. Core Components

#### audit_controls
Stores one row per business table.

Suggested columns:

| Column | Purpose |
|---|---|
| table_name | Business table name (PK) |
| audit_enabled | Admin toggle |
| audit_status | DISCOVERED, PREPARING, READY, REBUILD_REQUIRED, FAILED, DISABLED |
| audit_table_created | Technical verification |
| triggers_created | Technical verification |
| number_of_columns | Cached schema information |
| schema_hash | Last known schema fingerprint |
| retry_count | Consecutive failures |
| last_error | Last error message |
| last_error_at | Timestamp of latest error |
| last_prepared_at | Last successful preparation |
| last_integrity_check | Last verification |
| created_at | Timestamp |
| updated_at | Timestamp |

---

### 3. Stored Procedures

#### sync_audit_system()

Responsibilities:
- Scan INFORMATION_SCHEMA.TABLES.
- Ignore audit tables, migrations and system tables.
- Insert newly discovered business tables.
- Remove obsolete business tables.
- Compute schema hash.
- Populate metadata.

---

#### prepare_for_audit(table_name)

This is the ONLY procedure allowed to perform DDL.

Responsibilities:
1. Obtain advisory lock.
2. Verify current state.
3. Create audit table if missing.
4. Create triggers if missing.
5. Verify created objects.
6. Update metadata.
7. Release advisory lock.
8. Set READY or FAILED.

---

### 4. Advisory Locking

Before preparing any table:

GET_LOCK("prepare_<{table}>", timeout)

Only one preparation is allowed simultaneously.

When finished:

RELEASE_LOCK('prepare_<{table}>')

Purpose:
- Prevent concurrent trigger creation.
- Prevent duplicate audit tables.
- Prevent race conditions.

---

### 5. Transaction Strategy

DDL cannot be rolled back in MariaDB like normal DML.

Therefore prepare_for_audit() behaves as a logical transaction.

Sequence:

PREPARING
↓

Create audit table

↓

Create triggers

↓

Verify objects

↓

READY

If any step fails:

FAILED

↓

Store error

↓

Retry later

Metadata is only marked READY after successful verification.

---

### 6. Event Scheduler Health Check

On every database connection:

- Check event_scheduler.
- If OFF:
    - Attempt enabling.
    - If permission denied, log critical error.

---

### 7. Events

#### Discovery Event (few minutes)

Responsibilities:
- Discover new tables.
- Sync audit_controls.
- Remove deleted tables.

#### Integrity Event (few seconds)

Responsibilities:
- Detect missing audit tables.
- Detect missing triggers.
- Detect schema changes.
- Retry FAILED states.
- Repair dropped objects.
- Rebuild outdated infrastructure.

---

### 8. Runtime Workflow

Developer creates business table.

↓

Discovery Event inserts row into audit_controls.

↓

Admin enables auditing.

↓

audit_status = PREPARING

↓

Integrity Event executes prepare_for_audit().

↓

Audit table created.

↓

Triggers created.

↓

Verification.

↓

audit_status = READY

↓

Business INSERT/UPDATE/DELETE.

↓

Trigger writes directly into audit_<{table}>.

No queues are used.

---

### 9. Schema Changes

ALTER TABLE

↓

Integrity Event detects schema_hash mismatch.

↓

audit_status = REBUILD_REQUIRED

↓

Invalidate:
- audit_table_created
- triggers_created

↓

prepare_for_audit()

↓

Regenerate infrastructure

↓

READY

---

### 10. Failure Recovery

If preparation fails:

audit_status = FAILED

retry_count++

last_error updated

Integrity Event retries later.


# Part 2 — Example Scenarios

## Scenario 1 — New Table

CREATE TABLE customers

↓

Discovery Event

↓

audit_controls entry created

↓

Admin enables audit

↓

READY

↓

Auditing begins.

---

## Scenario 2 — Audit Disabled

Business transaction occurs.

No trigger exists or auditing is disabled.

No audit entry generated.

---

## Scenario 3 — Enable Audit

Admin enables.

Status becomes PREPARING.

Integrity Event prepares infrastructure.

Status becomes READY.

Only after READY is auditing guaranteed.

---

## Scenario 4 — Concurrent Preparation

Integrity Event A

↓

GET_LOCK succeeds

↓

Preparing...

Integrity Event B

↓

GET_LOCK fails

↓

Exits

↓

Runs later

No duplicate triggers are created.

---

## Scenario 5 — Trigger Deleted

DBA drops UPDATE trigger.

Integrity Event detects missing trigger.

prepare_for_audit()

↓

Trigger recreated.

---

## Scenario 6 — Audit Table Deleted

DBA drops audit_users.

Integrity Event detects missing table.

prepare_for_audit()

↓

Audit table recreated.

---

## Scenario 7 — Schema Changed

ALTER TABLE users ADD phone

↓

Hash mismatch

↓

REBUILD_REQUIRED

↓

Infrastructure regenerated

↓

READY

---

## Scenario 8 — Database Restart

Application reconnects.

Checks event_scheduler.

If OFF:

Attempts enabling.

Otherwise logs critical failure.


# Part 3 — Edge Cases and Failure Cases

## Edge Case 1

Admin enables audit and immediately performs DML.

Current handling:

Status remains PREPARING until infrastructure exists.

Audit is only guaranteed after READY.

---

## Edge Case 2

prepare_for_audit crashes halfway.

Example:

Audit table created.

Trigger creation fails.

Result:

audit_table_created = TRUE

triggers_created = FALSE

audit_status = FAILED

Integrity Event retries.

---

## Edge Case 3

Concurrent prepare_for_audit calls.

Solved using advisory locking.

---

## Edge Case 4

Manual trigger deletion.

Detected by Integrity Event.

Automatically recreated.

---

## Edge Case 5

Manual audit table deletion.

Detected by Integrity Event.

Automatically recreated.

---

## Edge Case 6

Schema altered while old triggers still exist.

Integrity Event detects schema hash mismatch.

Immediately invalidates infrastructure flags.

Triggers are regenerated before status returns to READY.

---

## Edge Case 7

Event Scheduler disabled.

Application health check detects it.

Attempts enabling.

Otherwise logs critical error.

---

## Edge Case 8

Connection loss.

New connection repeats scheduler health check.


# Part 4 — Final Suggestions

1. Keep runtime triggers extremely small.
2. Never perform DDL inside triggers.
3. Let only prepare_for_audit() perform DDL.
4. Use advisory locks around preparation.
5. Verify objects after creation before marking READY.
6. Use schema_hash to detect structural changes.
7. Keep Discovery and Integrity responsibilities separate.
8. Keep runtime auditing synchronous through triggers.
9. Avoid queues unless MariaDB limitations require asynchronous DDL.
10. Treat audit_controls metadata as operational truth for the audit engine while INFORMATION_SCHEMA remains the source for verification.
