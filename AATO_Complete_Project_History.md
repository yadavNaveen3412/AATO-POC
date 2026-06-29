# AATO Authorization POC – Complete Project History & Current State

## Project Overview

AATO (Aviation Authorization & Training Operations) Authorization POC is a backend-first proof of concept designed to validate an enterprise-grade authorization architecture before building full business functionality.

### Objectives
- RBAC (Role-Based Access Control)
- Multi-role users
- Permission overrides
- Permission resolution engine
- Middleware-based authorization enforcement
- Laravel Sanctum authentication
- React-based administration UI (POC frontend)
- Dockerized development environment

---

# Phase 1 – Initial Architecture Decisions

## Technology Stack

### Backend
- Laravel 12
- PHP 8.4 Alpine
- MariaDB
- Laravel Sanctum
- Docker Compose

### Frontend (POC)
- React
- Vite
- React Query
- Mantine UI

### Infrastructure
- Dockerized setup
- Dedicated MariaDB container
- Persistent volumes
- Non-root container execution

---

# Phase 2 – Authorization Data Model

## Core Tables

### users
Laravel default users table.

### roles
Stores application roles.

Examples:
- admin
- instructor
- examiner
- accountant

### permissions

Permission design was normalized.

Instead of:

courses.view

We store:

component = courses
capability = view

Benefits:
- Easier grouping
- Cleaner UI generation
- Better scalability

### role_permissions

Maps permissions to roles.

Additional field:

scope

Examples:
- own
- all

### user_roles

Many-to-many user-role assignments.

### user_permission_overrides

Stores user-specific grants and revokes.

Examples:

Grant:
- exams.review

Revoke:
- courses.edit

---

# Phase 3 – Seed Data

## Roles

Admin
Instructor
Examiner
Accountant

## Permissions

Courses
- view
- edit
- delete

Exams
- view
- review

Finance
- view
- export

Certificates
- sign

## Role Permission Matrix

### Admin
All permissions

### Instructor
courses.view
courses.edit
exams.view

### Examiner
exams.view
exams.review
certificates.sign

### Accountant
finance.view
finance.export

---

# Phase 4 – Permission Resolution System

Implemented:

PermissionResolverService

Responsibilities:

1. Collect permissions from all assigned roles
2. Merge permissions
3. Apply overrides
4. Return effective permissions

Example output:

{
  "courses": {
    "view": "own"
  },
  "exams": {
    "view": "all",
    "review": "all"
  }
}

Conflict strategy:
- Last processed permission wins
- Acceptable for POC

---

# Phase 5 – Authentication Layer

## Sanctum Integration

Implemented:

- Login API
- Logout API
- Authenticated user endpoint

Decision:
- Sanctum only
- No JWT
- No OAuth
- No refresh tokens

---

# Phase 6 – Middleware Authorization

Implemented custom permission middleware.

Usage:

permission:courses,view

Validation flow:

1. Authenticate user
2. Resolve permissions
3. Verify capability
4. Allow or deny request

---

# Phase 7 – Demo Protected APIs

Created demonstration endpoints.

Examples:

GET /api/courses

GET /api/exams

GET /api/finance

Purpose:
Validate authorization behavior.

---

# Phase 8 – Admin User Management APIs

Implemented:

POST /api/users

Create user and assign roles.

Role Management:

POST /api/users/{id}/roles

DELETE /api/users/{id}/roles/{role}

Permission Overrides:

Grant:
POST /api/users/{id}/permissions/grant

Revoke:
POST /api/users/{id}/permissions/revoke

---

# Phase 9 – Multi-Role Support

Implemented:

Users can have multiple roles simultaneously.

Example:

John Doe

Roles:
- Instructor
- Examiner

Effective permissions are merged.

---

# Phase 10 – Permission Override Evolution

Original Design:

Separate APIs:

- grant permission
- revoke permission

Later Refactor:

Request format:

{
  "grant": [uuid1, uuid2],
  "revoke": [uuid3]
}

New direction:

Single override handler processes:

- new grants
- new revokes
- updates existing overrides

Recommended HTTP Method:

PATCH

Reason:
Updates existing effective permission state rather than creating a brand-new resource.

---

# Phase 11 – UUID Migration

Major architecture update.

Converted authorization tables to UUIDs.

Affected:
- roles
- permissions
- pivots
- overrides

Required:
- migration updates
- seeder updates
- relationship updates

---

# Phase 12 – React Administration Frontend

## Purpose

Visualization and management of:

- Roles
- Permissions
- Workflows
- Overrides

---

# Frontend Architecture

## Stack

- React
- Vite
- Mantine UI
- React Query

## Major Pages

### Dashboard

Landing page.

### Roles Page

Displays:
- Roles
- Permissions
- Workflow stages
- Combinable roles

### Permission Matrix

Displays permissions grouped by:

component → capability

---

# Phase 13 – Workflow System

Introduced workflow stages.

Roles can be linked to:

workflow_stage_ids

Purpose:
Future approval chains.

---

# Phase 14 – Combinable Roles

Implemented support for:

combinable_role_ids

Allows definition of valid role combinations.

Example:

Instructor +
Examiner

Allowed

---

# Phase 15 – React Query Data Layer

Hooks implemented:

## useRoles()

Fetches roles.

Includes:
- permissions
- workflow stages
- combinable roles

## useWorkflows()

Fetches workflows.

## useAllPermissions()

Fetches permission catalog.

---

# Issues Resolved During Frontend Development

## Query Execution Issue

Problem:

useAllPermissions returned undefined.

Resolution:

Using async/await in queryFn.

---

## Role Page Refresh Issue

Problem:

Roles page loaded only after dashboard visit.

Investigated:
- Query initialization
- Hook order
- Cache state

---

## Permission Matrix Issue

Problem:

filter() error due to permission collection being a Set.

Resolved by converting to arrays before filtering.

---

## React Warnings

Handled:

- Rules of Hooks warnings
- NaN colSpan warnings
- React Router future flag warnings

---

# Phase 16 – Docker Environment

## Constraints

Developer machine:
- Linux
- No sudo access
- No local PHP
- No local React installation

Decision:

Everything runs inside Docker.

---

## Backend Container

PHP 8.4 Alpine

Features:
- Non-root execution
- Mounted volumes
- Composer support

---

## Database Container

MariaDB

Features:
- Persistent volume
- Project isolation

---

# Phase 17 – API Structure

Implemented authorization-focused API layer.

Key endpoints:

Authentication:
- login
- logout
- me

User Management:
- create user
- assign role
- remove role

Permission Management:
- override permissions

Demo Resources:
- courses
- exams
- finance

---

# Current Authorization Model

User
→ Many Roles

Role
→ Many Permissions

User
→ Many Permission Overrides

Permission
→ Component + Capability

Middleware
→ Uses PermissionResolverService

---

# Current Project Status

Completed:
- Docker environment
- Database schema
- Seeders
- Sanctum authentication
- RBAC
- Multi-role support
- Permission resolver
- Permission overrides
- Authorization middleware
- Admin user management APIs
- Workflow support
- Combinable roles
- React administration UI foundation
- Permission matrix UI

In Progress:
- Final permission override API refactor
- React role management polishing
- Workflow UI refinement

Future Enhancements:
- Advanced scope resolution
- Audit logs
- Permission inheritance visualization
- Production hardening
- Automated testing
- OpenAPI documentation

---

# Important Design Decisions

1. Authorization-first architecture.
2. Backend-only validation.
3. Permissions normalized as component/capability.
4. User-specific overrides supported.
5. Multi-role users supported.
6. Middleware enforcement preferred over controller checks.
7. Docker-first development.
8. React frontend only for administration and visualization.
