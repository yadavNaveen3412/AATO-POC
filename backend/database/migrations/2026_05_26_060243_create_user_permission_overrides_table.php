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
        Schema::create('user_permission_overrides', function (Blueprint $table) {
            $table->uuid('user_id');
            $table->uuid('permission_id');

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign('permission_id')
                ->references('id')
                ->on('permissions')
                ->cascadeOnDelete();

            // grant or revoke
            $table->enum('effect', [
                'grant',
                'revoke'
            ]);

            // own, all, assigned etc.
            $table->string('scope')->nullable();

            $table->timestamps();

            // Prevent duplicate override entries
            $table->unique(
                [
                    'user_id',
                    'permission_id',
                    'effect',
                    'scope'
                ],
                'user_perm_override_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_permission_overrides');
    }
};