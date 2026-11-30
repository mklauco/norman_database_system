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
            ->whereIn('dashboard_route_name', ['bioactivity.search.filter', 'bioactivity.home'])
            ->update(['dashboard_route_name' => 'bioactivity.home.index']);

        if (! DB::table('database_entities')->exists()
            || DB::table('database_entities')->where('code', 'bioactivity')->exists()) {
            return;
        }

        DB::table('database_entities')->insert([
            'name' => 'Bioactivity',
            'description' => 'The NORMAN Bioactivity Database provides experimental data on the biological activity and toxicity of chemicals relevant to water quality',
            'image_path' => 'fas fa-flask',
            'code' => 'bioactivity',
            'dashboard_route_name' => 'bioactivity.home.index',
            'number_of_records' => DB::table('bioactivities')->count(),
            'show_in_dashboard' => true,
            'has_templates' => true,
            'is_public' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Ownership cannot be distinguished from an existing or subsequently edited entry.
    }
};
