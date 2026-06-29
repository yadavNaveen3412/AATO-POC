<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('role_workflow_stages', function (Blueprint $table) {
            $table->uuid('role_id');
            $table->uuid('workflow_stage_id');

            $table->foreign('role_id')
                ->references('id')
                ->on('roles')
                ->cascadeOnDelete();

            $table->foreign('workflow_stage_id')
                ->references('id')
                ->on('workflow_stages')
                ->cascadeOnDelete();

            $table->boolean('can_act')
                ->default(true);

            $table->timestamps();

            $table->unique([
                'role_id',
                'workflow_stage_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_workflow_stages');
    }
};