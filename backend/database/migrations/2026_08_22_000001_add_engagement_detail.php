<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What there was to do, and when the learner did each part of it.
 *
 * Two additions answering two different gaps.
 *
 * `outline` is the course's own structure, read from the authoring tool's
 * player data at upload: how many blocks or slides each lesson holds, which of
 * them are questions, what each one is called. Everything else on an attempt is
 * derived from what the learner sent, which can only ever produce a numerator.
 * Without a denominator a report can say a learner viewed nine blocks and never
 * that they viewed nine of twenty-two, and it can never say what they skipped.
 *
 * `content_package_progress_events` is the timeline. Articulate reports
 * progress by overwriting one resume document, so the record it leaves is a
 * final position and not a history — by the time anyone reads it, every
 * intermediate state has been written over. Diffing each incoming document
 * against the one it replaces turns that into an append-only log of when each
 * block was first reached, which is the only way to say how long a learner
 * spent anywhere.
 */
return new class extends Migration {
    public function up(): void
    {
        /*
        | Guarded, and the table is dropped before it is built.
        |
        | MySQL has no transactional DDL, so a migration that fails half way
        | through stays half applied while its row is never written — and the
        | re-run then dies on the part that did succeed. This one failed
        | exactly that way once, on a foreign key whose generated name was two
        | characters over MySQL's 64-character limit, leaving the column added
        | and the table created without its constraint.
        |
        | Nothing here holds anything yet, so re-running is safe and starting
        | clean is better than reconciling a partial state.
        */
        if (! Schema::hasColumn('content_packages', 'outline')) {
            Schema::table('content_packages', function (Blueprint $table) {
                $table->json('outline')->nullable()->after('lessons');
            });
        }

        Schema::dropIfExists('content_package_progress_events');

        Schema::create('content_package_progress_events', function (Blueprint $table) {
            $table->uuid('id')->primary();

            /*
            | Named explicitly. Laravel derives a constraint name from the
            | table and column — here that came to 66 characters against
            | MySQL's limit of 64, and the failure arrives as a syntax error
            | that says nothing about which name is at fault.
            */
            $table->uuid('content_package_session_id');

            $table->foreign('content_package_session_id', 'progress_events_session_fk')
                ->references('id')
                ->on('content_package_sessions')
                ->cascadeOnDelete();

            // Ordinals, because that is what Articulate's resume document keys
            // on and therefore the only thing the two sides reliably share.
            $table->unsignedSmallInteger('lesson_index');
            $table->unsignedSmallInteger('block_index')->nullable();

            // viewed | complete | answered | lesson_started | lesson_complete
            $table->string('event', 24);

            // Whatever the transition carried: a response, a score, a retry
            // count. Kept as sent rather than flattened into columns, because
            // which fields exist depends on the block type.
            $table->json('detail')->nullable();

            /*
            | Microseconds. Rise writes its resume document after almost every
            | interaction, so several transitions can share a second — and this
            | column is the clock every duration on the screen is measured
            | against. At second resolution the ordering would be a coin toss.
            */
            $table->timestamp('at', 6);

            $table->index(['content_package_session_id', 'at'], 'progress_session_at_idx');
            $table->index(
                ['content_package_session_id', 'lesson_index', 'block_index'],
                'progress_session_block_idx'
            );
        });

        $this->sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('content_package_progress_events');

        Schema::table('content_packages', function (Blueprint $table) {
            $table->dropColumn('outline');
        });

        $this->sync();
    }

    /** Re-register the schema with the database-native audit engine. */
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
