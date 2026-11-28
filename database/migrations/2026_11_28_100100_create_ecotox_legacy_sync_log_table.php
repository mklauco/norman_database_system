<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ecotox_legacy_sync_log', function (Blueprint $table): void {
            $table->id();
            $table->uuid('run_id')->index();
            $table->string('table_name', 64);
            $table->string('record_key', 64);
            $table->string('action', 16)->comment('insert | update');
            $table->jsonb('before')->nullable()->comment('Old values of the columns an update changed');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['table_name', 'record_key'], 'idx_ecotox_legacy_sync_log_table_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecotox_legacy_sync_log');
    }
};
