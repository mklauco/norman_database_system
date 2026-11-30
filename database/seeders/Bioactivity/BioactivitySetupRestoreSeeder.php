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
 * Reverts BioactivitySetupSeeder, removing only the bioactivity role and entity.
 *
 * Not listed in DatabaseSeeder. Run by hand only:
 * php artisan db:seed --class="Database\Seeders\Bioactivity\BioactivitySetupRestoreSeeder" --force
 */
class BioactivitySetupRestoreSeeder extends Seeder
{
    public function run(): void
    {
        Telescope::stopRecording();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function (): void {
            $roles = Role::query()->where('name', 'bioactivity')->where('guard_name', 'web')->get();

            foreach ($roles as $role) {
                $role->users()->detach();
                $role->delete();
            }

            $entities = DatabaseEntity::query()->where('code', 'bioactivity')->delete();

            $this->command->info("Deleted {$roles->count()} role(s) 'bioactivity' and {$entities} database_entities row(s) 'bioactivity'.");
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command->info('Bioactivity setup restore seeder completed.');
    }
}
