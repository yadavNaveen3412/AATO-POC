<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('role_combinations', function (Blueprint $table) {
            $table->uuid('role_a_id');
            $table->uuid('role_b_id');

            $table->foreign('role_a_id')
                ->references('id')
                ->on('roles')
                ->cascadeOnDelete();

            $table->foreign('role_b_id')
                ->references('id')
                ->on('roles')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique(['role_a_id', 'role_b_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('role_combinations');
    }
};
