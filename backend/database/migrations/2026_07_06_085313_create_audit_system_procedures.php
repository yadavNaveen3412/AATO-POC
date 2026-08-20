<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // The audit engine is stored functions, procedures, triggers and
        // scheduled events — MariaDB features with no sqlite equivalent, so
        // there is nothing to translate. Skipping keeps the test suite able to
        // build a schema on the sqlite connection phpunit.xml configures;
        // anything that needs the audit trail itself has to run against MariaDB.
        if (! $this->supported()) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Helper Functions
        |--------------------------------------------------------------------------
        */

        DB::unprepared(
            require database_path('audit/helper functions/get_schema_hash.php')
        );

        DB::unprepared(
            require database_path('audit/helper functions/get_identity_columns.php')
        );

        DB::unprepared(
            require database_path('audit/helper functions/get_identity_column_names.php')
        );

        DB::unprepared(
            require database_path('audit/helper functions/get_json_object_columns.php')
        );

        DB::unprepared(
            require database_path('audit/helper functions/get_changed_columns_details.php')
        );

        /*
        |--------------------------------------------------------------------------
        | Core Procedures
        |--------------------------------------------------------------------------
        */

        DB::unprepared(
            require database_path('audit/procedures/create_audit_table.php')
        );

        DB::unprepared(
            require database_path('audit/procedures/create_audit_triggers.php')
        );

        DB::unprepared(
            require database_path('audit/procedures/drop_audit_triggers.php')
        );

        DB::unprepared(
            require database_path('audit/procedures/sync_audit_system.php')
        );

        DB::unprepared(
            require database_path('audit/procedures/verify_audit_infrastructure.php')
        );

        DB::unprepared(
            require database_path('audit/procedures/prepare_for_audit.php')
        );

        /*
        |--------------------------------------------------------------------------
        | Events
        |--------------------------------------------------------------------------
        */

        DB::unprepared(
            require database_path('audit/events/discovery_event.php')
        );

        DB::unprepared(
            require database_path('audit/events/integrity_event.php')
        );

        /*
        |--------------------------------------------------------------------------
        | Initial Discovery
        |--------------------------------------------------------------------------
        */

        DB::statement('CALL sync_audit_system()');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! $this->supported()) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Events
        |--------------------------------------------------------------------------
        */

        DB::unprepared('DROP EVENT IF EXISTS discovery_event');
        DB::unprepared('DROP EVENT IF EXISTS integrity_event');

        /*
        |--------------------------------------------------------------------------
        | Procedures
        |--------------------------------------------------------------------------
        */

        DB::unprepared('DROP PROCEDURE IF EXISTS prepare_for_audit');
        DB::unprepared('DROP PROCEDURE IF EXISTS verify_audit_infrastructure');
        DB::unprepared('DROP PROCEDURE IF EXISTS sync_audit_system');
        DB::unprepared('DROP PROCEDURE IF EXISTS drop_audit_triggers');
        DB::unprepared('DROP PROCEDURE IF EXISTS create_audit_triggers');
        DB::unprepared('DROP PROCEDURE IF EXISTS create_audit_table');

        /*
        |--------------------------------------------------------------------------
        | Helper Functions
        |--------------------------------------------------------------------------
        */

        DB::unprepared('DROP FUNCTION IF EXISTS get_changed_columns_details');
        DB::unprepared('DROP FUNCTION IF EXISTS get_json_object_columns');
        DB::unprepared('DROP FUNCTION IF EXISTS get_identity_column_names');
        DB::unprepared('DROP FUNCTION IF EXISTS get_identity_columns');
        DB::unprepared('DROP FUNCTION IF EXISTS get_schema_hash');
    }

    /** MariaDB and MySQL only — everything in this migration is server-side code. */
    private function supported(): bool
    {
        return DB::connection()->getDriverName() === 'mysql';
    }
};