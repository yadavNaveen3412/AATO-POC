# Automated Audit Trail System -- Complete Development Context

## Project Overview

The audit trail is being implemented as a **generic, database-driven
audit engine** for the existing Authorization POC.

**Technology Stack**

-   Database: **MariaDB**
-   Backend: **PHP Laravel**
-   Frontend: **React**
-   Database runs inside **Docker**
-   Laravel connects to MariaDB through Docker

## Functional Requirements

The system should automatically:

-   Discover every business table.
-   Register it in `audit_controls`.
-   Allow enabling/disabling auditing from the UI.
-   Create one audit table per business table.
-   Generate triggers automatically.
-   Record INSERT, UPDATE and DELETE operations.
-   Store complete row snapshots as JSON.
-   Be generic without hardcoding business table names.

Example:

``` text
users
↓

audit_users

courses
↓

audit_courses

roles
↓

audit_roles
```

## Design Decisions

### One Audit Table Per Business Table

Each business table gets its own audit table (e.g. `audit_users`,
`audit_courses`, `audit_roles`) instead of using one generic audit
table.

Reasons:

-   Faster querying
-   Simpler UI
-   Easier maintenance
-   Avoids a massive centralized audit table

### Audit Toggle

An `audit_controls` table stores:

-   `table_name`
-   `is_audited`

Triggers always exist and check `audit_controls.is_audited` before
writing audit records. This avoids creating and dropping triggers
whenever the UI toggle changes.

### Excluded Tables

The synchronization ignores:

-   `migrations`
-   `audit_controls`
-   Any table beginning with `audit_`

Current business tables:

-   courses
-   exams
-   permissions
-   roles
-   role_combinations
-   role_permissions
-   role_workflow_stages
-   users
-   user_permission_overrides
-   user_roles
-   workflows
-   workflow_stages

## Pivot Table Strategy

Pivot tables are audited as well because authorization changes are
critical.

Examples:

-   user_roles
-   role_permissions
-   role_workflow_stages
-   role_combinations

## Identity Resolution

Algorithm:

``` text
Try PRIMARY KEY
        │
        ▼
Found?
        │
      Yes → Use PK
        │
      No
        ▼
Find UNIQUE constraints
        ▼
Choose smallest UNIQUE constraint
```

Examples:

-   users → id
-   role_permissions → role_id + permission_id
-   role_workflow_stages → role_id + workflow_stage_id

`user_permission_overrides` was simplified to a unique constraint on:

``` text
(user_id, permission_id)
```

## Raw SQL Decision

The audit engine uses Raw SQL for:

-   information_schema
-   CREATE TABLE
-   CREATE TRIGGER
-   Trigger existence checks
-   Metadata discovery

## Components

### AuditSyncService

Responsibilities:

-   Discover business tables
-   Synchronize `audit_controls`
-   Create audit tables
-   Create triggers

Flow:

``` text
audit:sync
    ↓
Get Business Tables
    ↓
Sync audit_controls
    ↓
Read Columns
    ↓
Read Identity Columns
    ↓
Create Audit Tables
    ↓
Create Triggers
```

### ColumnReader

Provides:

-   `getColumns()`
-   `getIdentityColumns()`

Identity detection supports both primary keys and composite unique keys.

### AuditTableGenerator

Creates audit tables if they do not already exist.

Audit table structure:

-   audit_id
-   Identity columns
-   action_type
-   changed_at
-   changed_by_user_id
-   changed_by
-   old_row_data
-   new_row_data

### TriggerGenerator

Creates:

-   INSERT trigger
-   UPDATE trigger
-   DELETE trigger

Shared helper:

-   `generateJsonObject()`

Trigger logic:

-   INSERT → old=NULL, new=NEW JSON
-   UPDATE → old=OLD JSON, new=NEW JSON
-   DELETE → old=OLD JSON, new=NULL

Triggers remain permanent and check:

``` sql
audit_controls.is_audited
```

before writing audit records.

## User Context (Phase 4A)

Goal:

Record the authenticated Laravel user instead of the MariaDB connection
user.

Laravel sets session variables:

``` sql
SET @audit_user_id
SET @audit_user
SET @audit_user_email
```

Triggers use:

``` sql
COALESCE(@audit_user_id, NULL)
COALESCE(@audit_user, USER())
```

### Current Status

Middleware `SetAuditUserContext` has been created.

Issue identified:

The middleware currently runs before `auth:sanctum`, so:

``` php
Auth::check() // false
Auth::user()  // null
```

The fix is to register it as route middleware after `auth:sanctum`
instead of global middleware.

## Architectural Principles

1.  Generic implementation
2.  One audit table per business table
3.  Audit pivot tables
4.  Raw SQL for schema operations
5.  Idempotent synchronization
6.  Automatic schema discovery
7.  Permanent triggers controlled by `audit_controls`
8.  Centralized metadata in `ColumnReader`
9.  `AuditSyncService` acts only as the orchestrator

## Current Status

### Completed

-   audit_controls
-   Business table discovery
-   Column metadata reader
-   Identity column detection
-   Automatic audit table generation
-   Automatic INSERT trigger
-   Automatic UPDATE trigger
-   Automatic DELETE trigger
-   Trigger synchronization
-   Generic JSON generation
-   Pivot table support
-   Idempotent synchronization

### In Progress

-   Phase 4A: authenticated user context

### Planned

-   Automatic schema evolution
-   React UI
-   Audit history filters
-   Record comparison (old vs new JSON)
