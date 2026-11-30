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
        Schema::table('ecotox_main_3_changes', function (Blueprint $table): void {
            $table->softDeletes();
        });

        Schema::create('ecotox_main_3_change_colors', function (Blueprint $table): void {
            $table->id();
            $table->string('ecotox_id', 30);
            $table->string('column_name');
            $table->smallInteger('color');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['ecotox_id', 'column_name'], 'uq_ecotox_main_3_change_colors_cell');
            $table->index('user_id', 'idx_ecotox_main_3_change_colors_user_id');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecotox_main_3_change_colors');

        Schema::table('ecotox_main_3_changes', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }
};
