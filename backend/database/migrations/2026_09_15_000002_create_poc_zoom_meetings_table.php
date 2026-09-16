<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| One scheduled online class.
|
| The two identity columns are the whole architecture: host_account_id is the
| Zoom LICENCE the class runs on, instructor_user_id is the AATO PERSON
| authorised to teach it. Keeping them separate is what lets one licence serve
| many instructors.
*/

return new class extends Migration {
    public function up(): void
    {
        Schema::create('poc_zoom_meetings', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('course_id')->nullable()
                ->constrained('courses')->nullOnDelete();

            // WHOSE licence it runs on. Reassigned by re-allocation at start time.
            $table->foreignUuid('host_account_id')
                ->constrained('zoom_host_accounts')->restrictOnDelete();

            // WHO may press Start. Never appears in the Zoom record.
            $table->foreignUuid('instructor_user_id')
                ->constrained('users')->restrictOnDelete();

            $table->string('title');

            $table->dateTime('start_at');
            $table->smallInteger('duration_minutes')->unsigned();

            // Zoom's meeting number. Belongs to host_account_id and changes with it.
            $table->string('provider_meeting_uid')->nullable();

            /*
            | WHICH sitting. Null until the meeting is first opened, then
            | supplied by meeting.started.
            |
            | It matters more than it looks on Basic accounts: a 40-minute cut
            | reopens the same class the same day under a NEW uuid, so
            | provider_meeting_uid alone cannot say which sitting a webhook is
            | about, and matching on it would end the wrong one.
            */
            $table->string('provider_instance_uid')->nullable();

            // Zoom's answer, for learners. Replaced wholesale by re-allocation.
            $table->string('join_url')->nullable();

            $table->enum('status', ['scheduled', 'live', 'completed', 'cancelled'])
                ->default('scheduled');

            /*
            | Observed occupancy, as opposed to the planned window above.
            |
            | actual_start_at is stamped the moment the credential is handed
            | over, not when Zoom tells us — a webhook that never arrives must
            | not be the only thing that knows a class began.
            |
            | actual_end_at is written in exactly one place
            | (MeetingService::markEnded), guarded by WHERE actual_end_at IS
            | NULL, because the poll and the webhook will both fire for the
            | same meeting and the later one must not win.
            */
            $table->dateTime('actual_start_at')->nullable();
            $table->dateTime('actual_end_at')->nullable();

            $table->timestamps();

            // Planned occupancy — "may I book this account at 11:00?"
            $table->index(['host_account_id', 'start_at']);

            // Observed occupancy — "is this account running a class right now?"
            $table->index(['host_account_id', 'actual_start_at']);

            // Resolving a webhook to the row it is about.
            $table->index('provider_meeting_uid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poc_zoom_meetings');
    }
};
