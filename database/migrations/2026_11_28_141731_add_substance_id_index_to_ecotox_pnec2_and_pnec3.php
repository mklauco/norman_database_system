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
        Schema::table('ecotox_pnec3', function (Blueprint $table): void {
            $table->index('substance_id', 'idx_ecotox_pnec3_substance_id');
        });

        Schema::table('ecotox_pnec2', function (Blueprint $table): void {
            $table->index('substance_id', 'idx_ecotox_pnec2_substance_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ecotox_pnec3', function (Blueprint $table): void {
            $table->dropIndex('idx_ecotox_pnec3_substance_id');
        });

        Schema::table('ecotox_pnec2', function (Blueprint $table): void {
            $table->dropIndex('idx_ecotox_pnec2_substance_id');
        });
    }
};
