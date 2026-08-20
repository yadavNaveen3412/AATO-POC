<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Give the statement journal a sub-second arrival time.
     *
     * The journal is replayed in received_at order to rebuild an attempt, and a
     * whole session's statements arrive inside a second or two. At second
     * resolution that order is a tie broken by a random uuid, so the same
     * evidence could produce a different record on each rebuild — which makes a
     * reprojection useless as a repair and the journal weaker as evidence.
     *
     * Only MySQL needs this. Its TIMESTAMP truncates to whole seconds unless the
     * precision is declared; sqlite stores the column as text and keeps whatever
     * the model writes, so the format on ContentPackageStatement is enough there.
     *
     * DEFAULT is restated rather than dropped: MySQL silently adds
     * `ON UPDATE CURRENT_TIMESTAMP` to the first TIMESTAMP column in a table
     * that has no default of its own, and an append-only journal must not have
     * a column that rewrites itself.
     */
    public function up(): void
    {
        if (! $this->mysql()) {
            return;
        }

        DB::statement(
            'ALTER TABLE content_package_statements
             MODIFY received_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)'
        );
    }

    public function down(): void
    {
        if (! $this->mysql()) {
            return;
        }

        DB::statement(
            'ALTER TABLE content_package_statements
             MODIFY received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP'
        );
    }

    private function mysql(): bool
    {
        return DB::connection()->getDriverName() === 'mysql';
    }
};
