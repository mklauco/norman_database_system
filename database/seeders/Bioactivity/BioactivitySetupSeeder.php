<?php

declare(strict_types=1);

namespace Database\Seeders\Bioactivity;

use App\Models\DatabaseEntity;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive setup of the private Bioactivity module. Safe to run repeatedly.
 *
 * Also callable separately:
 * php artisan db:seed --class="Database\Seeders\Bioactivity\BioactivitySetupSeeder" --force
 *
 * Undo: php artisan db:seed --class="Database\Seeders\Bioactivity\BioactivitySetupRestoreSeeder" --force
 */
class BioactivitySetupSeeder extends Seeder
{
    public function run(): void
    {
        Telescope::stopRecording();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = Role::firstOrCreate(['name' => 'bioactivity', 'guard_name' => 'web']);
        $this->command->info($role->wasRecentlyCreated ? "Role 'bioactivity' created." : "Role 'bioactivity' already exists.");

        DB::transaction(function (): void {
            if (DatabaseEntity::query()->where('code', 'bioactivity')->exists()) {
                $this->command->info("database_entities row 'bioactivity' already exists, left as it is.");

                return;
            }

            DatabaseEntity::query()->create([
                'name' => 'Bioactivity',
                'description' => 'A database of bioactivity data',
                'image_path' => 'fas fa-microscope',
                'code' => 'bioactivity',
                'dashboard_route_name' => 'bioactivity.home.index',
                'last_update' => null,
                'number_of_records' => 0,
                'parent_id' => null,
                'show_in_dashboard' => true,
                'has_templates' => true,
                'is_public' => false,
            ]);
            $this->command->info("database_entities row 'bioactivity' inserted.");
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command->info('Bioactivity setup seeder completed.');
    }
}
