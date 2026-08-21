<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SCORM alongside cmi5.
 *
 * The two standards answer the same question and share almost no mechanism.
 * cmi5 content authenticates over HTTP and posts statements; SCORM content
 * reaches up the window hierarchy for a JavaScript object and reads and writes
 * a flat data model. So SCORM gets its own runtime tables rather than being
 * bent into the statement journal — a translation layer would make every
 * recorded value a claim about what we thought the content meant, and the
 * point of the journal is that it is what the content actually said.
 *
 * Two tables, for the same reason there are two elsewhere:
 *
 *  - `scorm_events` is append-only and is the evidence. Every value the content
 *    set, in the order it set them.
 *  - `scorm_values` is the current data model, which the content reads back on
 *    resume. Derived, and rebuildable from the events.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_packages', function (Blueprint $table) {
            /*
            | Which runtime this package speaks. Read from the manifest at
            | upload and never guessed: launching SCORM content against a cmi5
            | launch URL produces a course that loads, reports nothing, and
            | looks like it worked.
            */
            $table->string('standard', 12)->default('cmi5')->after('authoring_tool');

            // '1.2' or '2004'. Null for cmi5 packages.
            $table->string('scorm_version', 8)->nullable()->after('standard');
        });

        Schema::create('content_package_scorm_events', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('content_package_session_id');

            $table->foreign('content_package_session_id', 'scorm_events_session_fk')
                ->references('id')->on('content_package_sessions')->cascadeOnDelete();

            // initialize | set | commit | terminate
            $table->string('action', 12);

            // The data model element, e.g. cmi.core.lesson_status. Null for
            // calls that carry no element, like commit.
            $table->string('element')->nullable();

            $table->text('value')->nullable();

            // What the API returned, and the SCORM error code if it refused.
            $table->string('result', 16)->nullable();
            $table->string('error_code', 8)->nullable();

            /*
            | Microseconds. A SCORM course commits in bursts — a dozen values in
            | one call — and the order within a burst is what tells a reader
            | whether the score was set before or after the status.
            */
            $table->timestamp('at', 6);

            $table->index(['content_package_session_id', 'at'], 'scorm_events_session_at_idx');
        });

        Schema::create('content_package_scorm_values', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('content_package_session_id');

            $table->foreign('content_package_session_id', 'scorm_values_session_fk')
                ->references('id')->on('content_package_sessions')->cascadeOnDelete();

            $table->string('element');

            /*
            | Long, because cmi.suspend_data lives here. SCORM 1.2 caps it at
            | 4,096 characters and 2004 at 64,000 — this holds either without
            | the truncation that silently loses a learner's place.
            */
            $table->longText('value')->nullable();

            $table->timestamps();

            $table->unique(
                ['content_package_session_id', 'element'],
                'scorm_values_session_element_uq'
            );
        });

        $this->sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('content_package_scorm_values');
        Schema::dropIfExists('content_package_scorm_events');

        Schema::table('content_packages', function (Blueprint $table) {
            $table->dropColumn(['standard', 'scorm_version']);
        });

        $this->sync();
    }

    private function sync(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $exists = DB::selectOne(
            'SELECT 1 FROM information_schema.routines
             WHERE routine_schema = DATABASE() AND routine_name = ?',
            ['sync_audit_system']
        ) !== null;

        if ($exists) {
            DB::statement('CALL sync_audit_system()');
        }
    }
};
