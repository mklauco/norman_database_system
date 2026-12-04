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
        Schema::table('ecotox_pnec2', function (Blueprint $table): void {
            $table->text('cca_remark')->nullable();
            $table->text('application_domain')->nullable();
            $table->text('ad_evaluation_system')->nullable();
            $table->unique('norman_pnec_id', 'uq_ecotox_pnec2_norman_pnec_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ecotox_pnec2', function (Blueprint $table): void {
            $table->dropUnique('uq_ecotox_pnec2_norman_pnec_id');
            $table->dropColumn(['cca_remark', 'application_domain', 'ad_evaluation_system']);
        });
    }
};
