<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        /*
        | Every HTTP call the published package makes, as it was made.
        |
        | The statement journal answers "what did the content report". This
        | answers the different question of "what did the content SEND" — which
        | is not the same thing, because it includes the calls we answered with
        | a 404, the ones that failed authentication, the state documents we
        | store as opaque blobs, and the endpoints we have not implemented. A
        | package's behaviour cannot be characterised from the requests that
        | happened to succeed.
        |
        | A diagnostic, not evidence. It duplicates statement bodies, it holds
        | whatever the content chose to put in them, and it is switched off with
        | CMI5_TRACE=false.
        */
        Schema::create('content_package_traffic', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Null for a call made before the credential exists, or one that
            // never authenticated. Those are exactly the calls worth keeping.
            $table->foreignUuid('content_package_session_id')->nullable()
                ->constrained()->nullOnDelete();

            $table->string('method', 10);
            $table->string('path', 512);
            $table->json('query')->nullable();
            $table->json('request_headers')->nullable();
            $table->longText('request_body')->nullable();
            $table->unsignedInteger('request_bytes')->default(0);

            $table->unsignedSmallInteger('response_status');
            $table->longText('response_body')->nullable();
            $table->unsignedInteger('response_bytes')->default(0);

            $table->unsignedInteger('duration_ms')->default(0);

            // False when the request reached no endpoint of ours. This is the
            // column that says what Articulate wanted and did not get.
            $table->boolean('handled')->default(true);

            $table->timestamp('received_at', 6);

            $table->index(['content_package_session_id', 'received_at'], 'pkg_traffic_session_received_idx');
            $table->index('handled');
        });

        /*
        | xAPI Agent Profile documents.
        |
        | cmi5 puts learner preferences here — audio on/off, volume, playback
        | speed, captions, language — under the profile id
        | cmi5LearnerPreferences. Articulate's runtime reads it at startup and
        | writes it back when the learner changes a setting.
        |
        | Without this resource those calls 404 and every preference the learner
        | sets is discarded at the end of the session. It is scoped to the
        | learner rather than to a package or a registration, which is the whole
        | point: a preference follows the person across courses.
        */
        Schema::create('content_package_agent_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('profile_id', 255);

            $table->longText('document')->nullable();
            $table->string('content_type', 100)->default('application/octet-stream');

            $table->timestamps();

            $table->unique(['user_id', 'profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_package_agent_profiles');
        Schema::dropIfExists('content_package_traffic');
    }
};
