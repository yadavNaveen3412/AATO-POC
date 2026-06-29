<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('workflow_stages', function (Blueprint $table) {

            $table->uuid('id')->primary();

            $table->uuid('workflow_id');

            $table->foreign('workflow_id')
                ->references('id')
                ->on('workflows')
                ->cascadeOnDelete();

            $table->string('key');

            $table->string('display_name');

            /*
            |--------------------------------------------------------------------------
            | Workflow order
            |--------------------------------------------------------------------------
            */

            $table->unsignedInteger('sequence');

            $table->timestamps();

            $table->unique([
                'workflow_id',
                'key',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_stages');
    }
};