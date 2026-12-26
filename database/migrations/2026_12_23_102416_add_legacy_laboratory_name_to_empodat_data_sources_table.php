<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empodat_data_sources', function (Blueprint $table): void {
            $table->string('legacy_laboratory_name')->nullable()->after('laboratory2_id')->comment('Laboratory text as printed by the legacy database (NDS1)');
        });
    }

    public function down(): void
    {
        Schema::table('empodat_data_sources', function (Blueprint $table): void {
            $table->dropColumn('legacy_laboratory_name');
        });
    }
};
