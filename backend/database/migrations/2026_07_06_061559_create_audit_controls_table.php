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
        Schema::create('audit_controls', function (Blueprint $table) {
            // $table->uuid('id')->primary();

            $table->string('table_name', 100)->primary();

            $table->boolean('audit_enabled')->default(false);

            $table->enum('audit_status', [
                'UNREADY',
                'PREPARING',
                'READY',
                'FAILED',
            ])->default('UNREADY');

            $table->boolean('audit_table_created')->default(false);
            $table->boolean('triggers_created')->default(false);

            $table->unsignedInteger('number_of_columns')->default(0);

            $table->string('schema_hash', 32)->nullable();

            $table->unsignedInteger('retry_count')->default(0);

            $table->text('last_error')->nullable();

            $table->timestamp('last_error_at')->nullable();

            $table->timestamp('last_prepared_at')->nullable();

            $table->timestamp('last_integrity_check')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_controls');
    }
};
