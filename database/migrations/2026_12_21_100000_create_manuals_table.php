<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manuals', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 150)->unique();
            $table->string('title', 255);
            $table->string('description', 500)->nullable();
            $table->text('content');
            $table->jsonb('roles')->default('[]');
            $table->jsonb('route_names')->default('[]');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('created_by');
            $table->index('updated_by');
            $table->index('is_active');
        });

        DB::statement('CREATE INDEX manuals_route_names_gin ON manuals USING gin (route_names)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS manuals_route_names_gin');
        Schema::dropIfExists('manuals');
    }
};
