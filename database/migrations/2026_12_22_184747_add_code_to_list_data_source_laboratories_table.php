<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('list_data_source_laboratories', function (Blueprint $table): void {
            $table->string('code')->nullable()->after('name')->comment('Laboratory ID in the legacy database (NDS1), e.g. FI_73');
        });
    }

    public function down(): void
    {
        Schema::table('list_data_source_laboratories', function (Blueprint $table): void {
            $table->dropColumn('code');
        });
    }
};
