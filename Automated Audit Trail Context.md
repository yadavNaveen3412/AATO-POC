# Automated Audit Trail System – Project Context

## Technology Stack

* **Database:** MariaDB
* **Backend:** PHP (Laravel)
* **Frontend:** React

---

# Objective

Develop a generic, automated audit trail system that can audit any business table in the database with minimal manual intervention.

The frontend should provide an Audit Trail toggle for each table, allowing administrators to enable or disable auditing without modifying the database schema or recreating triggers.

The system should automatically handle newly added tables with a simple synchronization process rather than requiring developers to manually create audit tables or triggers.

---

# Functional Requirements

## 1. Audit Control

Create a table named `audit_control`.

Example structure:

```sql
audit_control
-------------
table_name      VARCHAR(...)
is_audited      BOOLEAN
```

Purpose:

* Contains one row for every business table.
* Determines whether auditing is enabled.
* Used by the frontend to display audit status.
* Updated when the user toggles auditing ON/OFF.

Example:

| table_name | is_audited |
| ---------- | ---------- |
| users      | TRUE       |
| courses    | FALSE      |
| roles      | TRUE       |

The React frontend will update only this table.

Example:

```sql
UPDATE audit_control
SET is_audited = FALSE
WHERE table_name = 'users';
```

No triggers should be created or dropped when this value changes.

---

# 2. Audit Tables

Each audited business table should have its own audit table.

Examples:

```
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

Audit tables should **not** themselves be audited and should **not** appear in `audit_control`.

Each audit table should contain fields similar to:

* audit_id
* record_id (primary key of the original row)
* action_type (INSERT / UPDATE / DELETE)
* changed_at
* changed_by_database
* changed_by_application
* old_row_data (JSON)
* new_row_data (JSON)

`record_id` allows efficient lookup of the history for a specific record without parsing JSON.

---

# 3. Audit Triggers

Each business table should have three triggers:

* AFTER INSERT
* AFTER UPDATE
* AFTER DELETE

The triggers should always exist.

They should first check whether auditing is enabled:

```text
IF audit_control.is_audited = TRUE
    Insert audit record
END IF;
```

Triggers should **never** be created or dropped when the user enables or disables auditing.

This avoids unnecessary DDL operations and keeps runtime behavior simple and efficient.

---

# 4. Capturing Changed Data

For every operation:

## INSERT

Store:

* new_row_data
* old_row_data = NULL

## UPDATE

Store:

* old_row_data
* new_row_data

## DELETE

Store:

* old_row_data
* new_row_data = NULL

The JSON should contain all column values of the affected row.

Since MariaDB/MySQL does not support `JSON_OBJECT(*)`, the trigger generation process must dynamically build `JSON_OBJECT(...)` using metadata from `information_schema.columns`.

---

# 5. User Information

Two different users should be recorded:

## Database User

Obtained using:

```sql
USER()
```

Example:

```
laravel@localhost
```

## Application User

Laravel should set a session variable before executing database operations.

Example:

```php
SET @audit_user_id = 5;
SET @audit_username = 'John Doe';
```

Triggers should use these session variables so audit records identify the authenticated application user rather than only the database connection user.

---

# 6. Automatic Setup

## Initial Idea

The original idea was:

1. When a new table is created
2. Automatically insert it into `audit_control`
3. Automatically create its audit table
4. Automatically generate triggers

However, MariaDB does **not** support DDL triggers such as:

* AFTER CREATE TABLE
* AFTER ALTER TABLE
* AFTER DROP TABLE

Therefore, this approach is not possible.

---

# 7. Proposed Solution

Instead of relying on database events, create a synchronization procedure (or Artisan command) that can be executed whenever the schema changes.

Example:

```sql
CALL generate_audit_system();
```

This process should:

1. Scan all business tables in the schema.
2. Ignore tables beginning with `audit_`.
3. Insert missing rows into `audit_control`.
4. Create missing audit tables.
5. Create missing triggers.
6. Skip objects that already exist.

The synchronization should be **idempotent**, meaning it can be executed multiple times safely without creating duplicates or errors.

Typical workflow:

```
Developer creates new table
        │
        ▼
Run generate_audit_system()
        │
        ├── Add row to audit_control
        ├── Create audit_<table>
        └── Create INSERT/UPDATE/DELETE triggers
```

---

# 8. Frontend Responsibilities (React)

The React application should:

* Display all entries from `audit_control`.
* Allow administrators to enable or disable auditing.
* Update only the `is_audited` flag.
* Not perform any database object creation.
* Optionally provide a "Synchronize Audit System" action that invokes the backend endpoint to run the synchronization process after new migrations are deployed.

---

# 9. Backend Responsibilities (Laravel)

Laravel should:

* Provide APIs to retrieve and update `audit_control`.
* Expose an endpoint or Artisan command to execute the audit synchronization process.
* Set application user session variables (`@audit_user_id`, `@audit_username`) for every database session so triggers can record the authenticated user.
* Handle authorization so only privileged users can manage audit settings.

---

# Overall Architecture

```
                    React UI
                        │
            Toggle Audit ON/OFF
                        │
                Laravel REST API
                        │
                audit_control table
                        │
        +---------------+---------------+
        |                               |
        |                               |
   is_audited = TRUE              is_audited = FALSE
        │                               │
        ▼                               ▼
 Existing Database Triggers        Existing Database Triggers
        │                               │
        │                      Skip audit logging
        ▼
Insert audit record into
audit_<table>

--------------------------------------------

Schema Changes

Create New Table
        │
        ▼
Run generate_audit_system()
        │
        ├── Insert into audit_control
        ├── Create audit table
        └── Create required triggers
```

## Design Goals

* Fully generic solution requiring minimal manual work.
* One audit table per business table.
* Runtime enable/disable through the UI without recreating triggers.
* Automatic onboarding of newly added tables through a synchronization process.
* Idempotent setup process safe to execute multiple times.
* Efficient querying of audit history using `record_id`.
* Capture both database user and authenticated application user.
* Compatible with MariaDB limitations (no DDL triggers, no `JSON_OBJECT(*)` support).

