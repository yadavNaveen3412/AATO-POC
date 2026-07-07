# Automated Audit Trail -- Current Implementation Context

## Objective

Build a database-driven audit trail framework for the AATO RBAC POC with
minimal application code.

## Design Goals

-   Database-driven auditing
-   Dynamic audit table and trigger creation
-   No audit tables unless auditing is enabled
-   Automatic discovery of business tables
-   Automatic recovery from schema changes
-   Idempotent procedures
-   Event Scheduler for orchestration
-   Triggers for runtime auditing

## Implemented Components

### Discovery Engine

Implemented: - audit_controls table - sync_audit_system() -
get_schema_hash() - get_identity_columns() - create_audit_table() - get_json_object_columns() - get_changed_columns_details() - get_identity_column_names()

the ones starting with 'get' are stored functions and create_audit_table and sync_audit_system are procedures.

get_identity_columns is to get identity columns to create audit_tables
get_identity_column_names is for triggers to insert values in these audit tables.

### audit_controls

Fields: - id (UUID) - table_name - audit_enabled - audit_status
(UNREADY, PREPARING, READY, FAILED) - audit_table_created -
triggers_created - number_of_columns - schema_hash - retry_count -
last_error - last_error_at - last_prepared_at - last_integrity_check -
timestamps

### Helper Functions

Implemented: - get_schema_hash() - get_identity_columns() -
get_json_object_columns() - get_changed_columns_expression()

### Dynamic Audit Table

Implemented: - create_audit_table()

Creates: - audit_id - identity columns - audit_action -
audit_timestamp - db_user - app_user_id - app_username - old_row_data -
new_row_data - changed_columns

## Current Progress

Completed: - Discovery Engine - Metadata synchronization - Schema
hashing - Identity discovery - JSON helper generation - Changed-column
helper - Dynamic audit table creation

## Remaining Work

### create_audit_triggers()

Generate: - AFTER INSERT - AFTER UPDATE - AFTER DELETE

### prepare_for_audit()

Flow: - GET_LOCK() - PREPARING - create_audit_table() -
create_audit_triggers() - Verify - READY - Release lock

On failure: - FAILED - retry_count++ - last_error

### Discovery Event

Calls: CALL sync_audit_system();

### Integrity Event

Responsibilities: - Detect UNREADY tables - Call prepare_for_audit() -
Detect schema changes - Rebuild audit infrastructure - Retry FAILED
states

## Runtime Workflow

1.  Table discovered
2.  Entry added to audit_controls
3.  Admin enables audit
4.  Integrity Event calls prepare_for_audit()
5.  Audit table created
6.  Triggers created
7.  Status READY
8.  Triggers capture INSERT/UPDATE/DELETE

## Concurrency

-   GET_LOCK() around preparation
-   Idempotent procedures
-   Safe retries
-   Serialized rebuild per table

## End Goal

A fully autonomous database-managed audit framework where Laravel
only: - Sets session variables - Enables/disables auditing

Everything else (discovery, preparation, verification, repair and
runtime auditing) is handled by MariaDB.
