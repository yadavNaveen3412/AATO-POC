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
        Schema::create('user_slack_accounts', function (Blueprint $table) {
            $table->foreignUuid('user_id')
                ->primary()
                ->constrained()
                ->cascadeOnDelete();

            // Slack Workspace
            $table->string('team_id');
            $table->string('team_name');

            // Slack User
            $table->string('slack_user_id');

            // OAuth Tokens
            $table->longText('access_token');
            $table->longText('refresh_token')->nullable();

            // Token Expiry
            $table->timestamp('expires_at')->nullable();

            // Connection Status
            $table->boolean('connected')->default(true);
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_used_at')->nullable();

            $table->timestamps();

            $table->index('slack_user_id');
            $table->index('team_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_slack_accounts');
    }
};