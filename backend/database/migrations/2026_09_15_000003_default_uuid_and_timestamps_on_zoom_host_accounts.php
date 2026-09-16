<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Let the database fill `id`, `created_at` and `updated_at` on zoom_host_accounts.
|
| ── WHY: THE POOL IS ADMINISTERED BY HAND
|
| Every other table here is written through Eloquent, which supplies all three.
| This one is different: adding a Zoom licence to the pool is an operational act
| — somebody opens a database client and inserts a row — and having to invent a
| UUID and two timestamps to do it is friction with no purpose. There is no
| screen for managing pool accounts and there should not be one in a POC.
|
| ── ⚠️ THIS DOES NOT REPLACE HasUuids, AND BOTH STAY
|
| The model still generates an id on create, so the column default is never
| reached from Eloquent — it exists purely for hand-written INSERTs. Removing
| HasUuids to "rely on the default" would break `ZoomHostAccount::create()`,
| because Eloquent needs the key it just inserted and MariaDB will not report a
| defaulted non-AUTO_INCREMENT primary key back to it.
|
| ── ⚠️ THE TWO ROUTES PRODUCE DIFFERENT UUID VERSIONS, AND THAT IS FINE
|
| Laravel's HasUuids emits UUIDv7 (time-ordered, via Str::uuid7); MariaDB's
| uuid() emits UUIDv1 (time-and-MAC). Both are 36-character strings and both work
| as keys, so rows created by the two routes interoperate — they just will not
| sort into one sequence. Nothing here depends on that ordering.
|
| ── ⚠️ ON UPDATE CURRENT_TIMESTAMP CHANGES RAW-SQL BEHAVIOUR
|
| Eloquent sets updated_at itself, so this is invisible from the application. A
| hand-written UPDATE will now bump updated_at too, which is the point — a row
| edited in a database client should not keep claiming it was last touched when
| the seeder ran.
|
| Requires MariaDB 10.2+ for an expression in DEFAULT. The POC runs
| `mariadb:latest`.
*/

return new class extends Migration {
    public function up(): void
    {
        /*
        | Raw DDL because Blueprint cannot express a function as a default —
        | `->default(DB::raw('uuid()'))` is rejected for a primary key on
        | MODIFY, and the timestamps need ON UPDATE, which has no Blueprint
        | equivalent at all.
        |
        | No CHARACTER SET clause on purpose: omitting it inherits the table's,
        | which is what these columns already use. Naming one risks silently
        | rewriting the column to a different collation from the rest of the
        | schema.
        */
        DB::statement('
            ALTER TABLE zoom_host_accounts
                MODIFY id CHAR(36) NOT NULL DEFAULT uuid(),
                MODIFY created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                MODIFY updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ');
    }

    public function down(): void
    {
        DB::statement('
            ALTER TABLE zoom_host_accounts
                MODIFY id CHAR(36) NOT NULL,
                MODIFY created_at TIMESTAMP NULL DEFAULT NULL,
                MODIFY updated_at TIMESTAMP NULL DEFAULT NULL
        ');
    }
};
