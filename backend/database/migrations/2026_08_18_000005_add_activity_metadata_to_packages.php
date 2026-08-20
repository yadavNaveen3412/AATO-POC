<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * The rest of what cmi5.xml says about the course.
     *
     * Read at ingest but discarded until now, because nothing needed it. The
     * xAPI Activities resource does: it is how content asks the LRS what an
     * activity actually is, and answering with an id and nothing else makes the
     * question pointless.
     */
    public function up(): void
    {
        Schema::table('content_packages', function (Blueprint $table) {
            $table->text('description')->nullable()->after('title');

            // From the langstring's own lang attribute. An xAPI language map
            // has to be keyed by a language, and assuming en-US for a course
            // written in something else is the kind of small untruth that makes
            // a record stop being worth reading.
            $table->string('language', 12)->default('en')->after('description');
        });

        if ($this->auditable()) {
            DB::statement('CALL sync_audit_system()');
        }
    }

    public function down(): void
    {
        Schema::table('content_packages', function (Blueprint $table) {
            $table->dropColumn(['description', 'language']);
        });

        if ($this->auditable()) {
            DB::statement('CALL sync_audit_system()');
        }
    }

    private function auditable(): bool
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return false;
        }

        return DB::selectOne(
            'SELECT 1 FROM information_schema.routines
             WHERE routine_schema = DATABASE() AND routine_name = ?',
            ['sync_audit_system']
        ) !== null;
    }
};
