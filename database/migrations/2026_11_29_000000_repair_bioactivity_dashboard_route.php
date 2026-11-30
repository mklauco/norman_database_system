<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('database_entities')
            ->where('code', 'bioactivity')
            ->whereIn('dashboard_route_name', ['bioactivity.home', 'bioactivity.search.filter'])
            ->update(['dashboard_route_name' => 'bioactivity.home.index']);
    }

    public function down(): void
    {
        // The previous route cannot be determined for each updated row.
    }
};
