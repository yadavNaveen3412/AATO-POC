<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        /*
        | An uploaded cmi5 package (Articulate Storyline or Rise output).
        |
        | Immutable once active: a revision is a NEW ROW, never an edit. A
        | learner's training record points at the exact version they studied,
        | and that has to stay true after the content changes.
        */
        Schema::create('content_packages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version_number');

            $table->string('title');
            $table->enum('authoring_tool', ['storyline', 'rise', 'other'])->nullable();

            // Where the unzipped tree lives on the configured disk.
            $table->string('storage_path', 512);

            // index_lms.html (Storyline) | indexAPI.html (Rise) — PARSED from
            // cmi5.xml at ingest, never assumed. The two products differ, and
            // hard-coding either one silently breaks the other.
            $table->string('entry_path');

            // The publisher's course id. Observed, not authoritative: we mint
            // our own version_number. Compared against the previous version at
            // upload — a changed id means the LRS history for this course has
            // fragmented, which is a human decision, not something to swallow.
            $table->string('activity_id', 512);

            // The AU's id. THIS is what goes in the activityId launch param.
            $table->string('au_id', 512)->nullable();

            $table->enum('move_on', [
                'passed',
                'completed',
                'completed_and_passed',
                'completed_or_passed',
                'not_applicable',
            ])->nullable();
            $table->decimal('mastery_score', 4, 3)->nullable();

            // Proves the package being served is the package that was approved.
            $table->char('sha256', 64)->nullable();

            $table->enum('status', ['draft', 'active', 'superseded'])->default('draft');
            $table->foreignUuid('uploaded_by')->constrained('users');
            $table->timestamp('published_at')->nullable();
            $table->text('change_notes')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'version_number']);
            $table->index(['course_id', 'status']);
        });

        /*
        | One launch = one attempt. Append-only.
        |
        | This is the training record. content_packages is restricted on delete
        | from here on purpose: a package a learner studied cannot be removed.
        */
        Schema::create('content_package_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('content_package_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();

            // cmi5 registration — stable across sessions of the same attempt at
            // the same course. The session id is this row's own uuid.
            $table->uuid('registration');
            $table->enum('launch_mode', ['normal', 'browse', 'review'])->default('normal');

            $table->timestamp('launched_at')->useCurrent();
            $table->timestamp('initialized_at')->nullable();
            $table->timestamp('terminated_at')->nullable();

            // Held SEPARATELY on purpose. cmi5 splits them so that "finished
            // but failed" is expressible — which is the state an auditor asks
            // about, and the one SCORM 1.2 cannot represent.
            $table->enum('completion', ['unknown', 'completed', 'incomplete'])->default('unknown');
            $table->enum('success', ['unknown', 'passed', 'failed'])->default('unknown');

            $table->decimal('score_scaled', 4, 3)->nullable();

            // Recorded course duration, NOT verified attention: the authoring
            // tool keeps counting while the learner switches tabs. Do not
            // present this as evidenced training hours.
            $table->unsignedInteger('duration_seconds')->default(0);

            $table->boolean('satisfied')->default(false);  // moveOn criterion met
            $table->timestamp('satisfied_at')->nullable();

            $table->string('launch_ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->timestamps();

            $table->index(['user_id', 'content_package_id']);
            $table->index('registration');
        });

        /*
        | Raw xAPI, exactly as received. Never updated, never deleted.
        |
        | Every derived number on content_package_sessions is reproducible from
        | this table. That is what makes the record defensible.
        */
        Schema::create('content_package_statements', function (Blueprint $table) {
            $table->uuid('id')->primary();               // the statement's own UUID
            $table->foreignUuid('content_package_session_id')->nullable()
                ->constrained()->nullOnDelete();
            $table->string('verb_id', 512);
            $table->json('raw');
            $table->timestamp('received_at')->useCurrent();

            $table->index('content_package_session_id');
            $table->index('verb_id');
        });

        /*
        | xAPI State API documents.
        |
        | Two things live here: LMS.LaunchData, which we generate and the AU
        | reads at startup, and the AU's own resume state. The resume blob is
        | why cmi5 has no equivalent of SCORM's 4,096-character suspend_data
        | ceiling — it is a document, not a data-model field.
        */
        Schema::create('content_package_states', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('content_package_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('registration');
            $table->string('state_id', 255);

            $table->longText('document')->nullable();
            $table->string('content_type', 100)->default('application/octet-stream');

            $table->timestamps();

            $table->unique(
                ['content_package_id', 'user_id', 'registration', 'state_id'],
                'uq_state_scope'
            );
        });

        /*
        | The two credentials of a cmi5 launch.
        |
        | The FETCH token rides in the launch URL. It is short-lived and single
        | use, and it buys exactly one thing: the AU POSTs it back once and
        | receives the AUTH token, which is what actually authorises its LRS
        | calls for the rest of the session.
        |
        | That indirection is cmi5's answer to plain xAPI, which hands the
        | browser a long-lived LRS credential in a query string — where it
        | lands in history, logs and referrers.
        |
        | Neither token is stored, only its hash. Single use is enforced by
        | stamping consumed_at rather than deleting the row, so a replay shows
        | up as an attempt instead of as a missing record.
        */
        Schema::create('content_package_launch_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('content_package_session_id')->constrained()->cascadeOnDelete();

            $table->char('token_hash', 64)->unique();          // fetch token
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();

            $table->char('auth_token_hash', 64)->nullable()->unique();
            $table->timestamp('auth_expires_at')->nullable();

            $table->timestamps();

            $table->index('expires_at');
        });

        /*
        | Register the two evidential tables with the database-native audit
        | engine.
        |
        | Deliberately NOT content_package_statements: it is already append-only
        | and it is the highest-volume table here, so shadowing it doubles every
        | write for no evidence the journal does not already carry.
        */
        if (Schema::hasTable('audit_controls')) {
            DB::table('audit_controls')->insertOrIgnore([
                ['table_name' => 'content_packages', 'audit_enabled' => true],
                ['table_name' => 'content_package_sessions', 'audit_enabled' => true],
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('audit_controls')) {
            DB::table('audit_controls')
                ->whereIn('table_name', ['content_packages', 'content_package_sessions'])
                ->delete();
        }

        Schema::dropIfExists('content_package_launch_tokens');
        Schema::dropIfExists('content_package_states');
        Schema::dropIfExists('content_package_statements');
        Schema::dropIfExists('content_package_sessions');
        Schema::dropIfExists('content_packages');
    }
};
