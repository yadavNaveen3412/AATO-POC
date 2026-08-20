<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('content_packages', function (Blueprint $table) {
            /*
            | OUR pass mark, as a scaled 0..1 fraction.
            |
            | mastery_score is what the author declared in cmi5.xml and is left
            | alone — it is evidence of what the package said. required_score is
            | the standard the training organisation applies, and it is the one
            | pass/fail is decided against.
            |
            | The two exist separately because they disagree in practice. A Rise
            | package published with "track using course completion" reports
            | passed the moment the last page is viewed and never sends a score
            | at all, so trusting the content's own verdict puts a pass in the
            | training record that no evidence supports.
            */
            $table->decimal('required_score', 4, 3)->nullable()->after('mastery_score');

            /*
            | The course's lessons, read out of the <objectives> block in
            | cmi5.xml: id -> title. Rise bookmarks and resume state identify
            | the learner's position by lesson id only, so without this map the
            | position is an opaque string.
            */
            $table->json('lessons')->nullable()->after('required_score');

            /*
            | What the authoring tool baked into the published package about how
            | it will report. Read at ingest and kept, because it is the only
            | place the tracking decision is visible to us, and it is made in
            | Articulate where we cannot enforce anything.
            */
            $table->json('driver_config')->nullable()->after('lessons');

            $table->string('launch_method', 20)->nullable()->after('driver_config');
        });

        Schema::table('content_package_sessions', function (Blueprint $table) {
            /*
            | What the CONTENT claimed, kept separately from what the record
            | says. When the two disagree, an auditor can see both and see why.
            */
            $table->enum('au_success', ['unknown', 'passed', 'failed'])
                ->default('unknown')->after('success');

            $table->enum('success_source', ['au', 'lms'])->default('au')->after('au_success');

            $table->string('success_note', 255)->nullable()->after('success_source');

            /*
            | xAPI makes every score property optional and Articulate reports a
            | quiz as raw out of 100 with no scaled value. Keeping the raw
            | triple means the mark is recoverable exactly as it was reported.
            */
            $table->decimal('score_raw', 9, 3)->nullable()->after('score_scaled');
            $table->decimal('score_min', 9, 3)->nullable()->after('score_raw');
            $table->decimal('score_max', 9, 3)->nullable()->after('score_min');

            $table->unsignedTinyInteger('progress_percent')->nullable()->after('score_max');

            $table->timestamp('last_activity_at')->nullable()->after('progress_percent');
        });

        // Carry the author's declared mastery score forward as the starting
        // pass mark. Packages that declared none are left null, which is the
        // state that makes the approver choose one.
        DB::table('content_packages')
            ->whereNotNull('mastery_score')
            ->update(['required_score' => DB::raw('mastery_score')]);

        // Both tables are audited. The shadow table and its triggers are built
        // from the live column list, so they have to be rebuilt now rather than
        // at the next tick of the discovery event.
        if ($this->supported()) {
            DB::statement('CALL sync_audit_system()');
        }
    }

    public function down(): void
    {
        Schema::table('content_package_sessions', function (Blueprint $table) {
            $table->dropColumn([
                'au_success', 'success_source', 'success_note',
                'score_raw', 'score_min', 'score_max',
                'progress_percent', 'last_activity_at',
            ]);
        });

        Schema::table('content_packages', function (Blueprint $table) {
            $table->dropColumn(['required_score', 'lessons', 'driver_config', 'launch_method']);
        });

        if ($this->supported()) {
            DB::statement('CALL sync_audit_system()');
        }
    }

    /**
     * The audit engine is stored procedures, triggers and events. sqlite — what
     * the test suite runs on — has none of them, and a database where the audit
     * migration has not run has none either, so both are checked rather than
     * assumed: a migration that fails on a missing procedure blocks a schema
     * change that had nothing to do with auditing.
     */
    private function supported(): bool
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
