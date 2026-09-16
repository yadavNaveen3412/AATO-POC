<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| The pool: the licensed Zoom identities AATO owns and lends out.
|
| Named for what it holds — host identity, not a room. A room is a place; a
| pool entry is a licensed identity, and the difference is the whole design.
| An instructor is handed a credential belonging to one of these accounts and
| never signs into Zoom themselves, so AATO needs licences equal to the number
| of CONCURRENT classes rather than the number of instructors.
*/

return new class extends Migration {
    public function up(): void
    {
        Schema::create('zoom_host_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // 'AATO Zoom Host 1' — what the instructor sees they are hosting on.
            $table->string('label');

            // The account's email. Zoom accepts an email wherever it wants a userId.
            $table->string('zoom_user_id')->unique();

            /*
            | How many meetings this account can host at once.
            |
            | Data rather than code so that the occupancy checks read
            | COUNT(overlapping) < max_concurrent instead of "does any
            | overlapping row exist" — a plan upgrade then becomes a seeder
            | change rather than a hunt through every query.
            |
            | ⚠️ Do not set it above 1 without testing. Basic and Pro both allow
            | one live meeting per host, Zoom's concurrent-meeting capability has
            | to be enabled on the account, and it is not obvious that two
            | instructors can each hold a ZAK for the SAME host and run separate
            | classes — they would both be that one Zoom identity, with the
            | recordings and the host name to match.
            */
            $table->tinyInteger('max_concurrent')->unsigned()->default(1);

            /*
            | ⚠️ "Enabled for use at all" — an admin switch, changed by a person.
            | It does NOT mean "currently in a meeting". Occupancy is derived
            | from poc_zoom_meetings and never stored; if a busy flag is ever
            | added it must be called in_use, or the two collide in a WHERE
            | clause and the bug reads as a scheduling fault.
            */
            $table->boolean('is_active')->default(true);

            /*
            | ⚠️ `id` and these two get DATABASE-LEVEL DEFAULTS in
            | 2026_09_15_000003 — uuid() and CURRENT_TIMESTAMP — so that a pool
            | account can be added with a hand-written INSERT. Blueprint cannot
            | express a function default, which is why it is a separate ALTER
            | rather than part of this create.
            */
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zoom_host_accounts');
    }
};
