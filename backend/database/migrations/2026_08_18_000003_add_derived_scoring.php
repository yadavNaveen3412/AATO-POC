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
            | Where this version's mark comes from.
            |
            | 'reported' — the score the content sends, and nothing else. The
            |   assessment engine graded it; we record it. This is right.
            |
            | 'questions' — when the content sends no score, work one out from
            |   the question-level statements it did send. A fallback for a
            |   package that cannot be republished, never a preference: it is
            |   the LMS reconstructing a result the content already computed and
            |   declined to send, and it can disagree with the authoring tool's
            |   own grading over partial credit, retry rules and unreached
            |   questions.
            |
            | A reported score always wins where one arrives.
            */
            $table->enum('score_policy', ['reported', 'questions'])
                ->default('reported')->after('required_score');
        });

        Schema::table('content_package_sessions', function (Blueprint $table) {
            // Never inferred at read time. Whether a mark was graded by the
            // content or reconstructed here is part of the record.
            $table->enum('score_source', ['reported', 'derived'])
                ->nullable()->after('score_max');
        });

        if ($this->auditable()) {
            DB::statement('CALL sync_audit_system()');
        }
    }

    public function down(): void
    {
        Schema::table('content_package_sessions', function (Blueprint $table) {
            $table->dropColumn('score_source');
        });

        Schema::table('content_packages', function (Blueprint $table) {
            $table->dropColumn('score_policy');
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
