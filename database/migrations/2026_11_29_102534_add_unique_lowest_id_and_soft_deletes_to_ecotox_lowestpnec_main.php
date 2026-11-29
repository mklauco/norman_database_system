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
        Schema::table('ecotox_lowestpnec_main', function (Blueprint $table): void {
            $table->dropIndex('ecotox_lowestpnec_main_lowest_id_index');
            $table->unique('lowest_id', 'uq_ecotox_lowestpnec_main_lowest_id');
            $table->index('substance_id', 'idx_ecotox_lowestpnec_main_substance_id');
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ecotox_lowestpnec_main', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropIndex('idx_ecotox_lowestpnec_main_substance_id');
            $table->dropUnique('uq_ecotox_lowestpnec_main_lowest_id');
            $table->index('lowest_id', 'ecotox_lowestpnec_main_lowest_id_index');
        });
    }
};
