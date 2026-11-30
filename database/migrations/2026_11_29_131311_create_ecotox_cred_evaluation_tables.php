<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The per-question CRED evaluations and score options of legacy (ecotox.cred_evaluation_main,
 * cred_evaluation_sub, cred_score_options), plus soft delete and the legacy key on
 * ecotox_cred_evaluation_final; no data written.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ecotox_cred_evaluation_main', function (Blueprint $table): void {
            $table->id();
            $table->string('ecotox_id', 50);
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->smallInteger('cred_main_question_number');
            $table->smallInteger('score');
            $table->text('cred_data_comment')->nullable()->default(null);
            $table->dateTime('cred_data_date')->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['ecotox_id', 'user_id', 'cred_main_question_number'], 'uq_ecotox_cred_evaluation_main_key');
            $table->index('ecotox_id', 'idx_ecotox_cred_evaluation_main_ecotox_id');
            $table->index('user_id', 'idx_ecotox_cred_evaluation_main_user_id');
        });

        Schema::create('ecotox_cred_evaluation_sub', function (Blueprint $table): void {
            $table->id();
            $table->string('ecotox_id', 50);
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('cred_sub_question_number', 5);
            $table->smallInteger('score');
            $table->text('cred_data_comment')->nullable()->default(null);
            $table->dateTime('cred_data_date')->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['ecotox_id', 'user_id', 'cred_sub_question_number'], 'uq_ecotox_cred_evaluation_sub_key');
            $table->index('ecotox_id', 'idx_ecotox_cred_evaluation_sub_ecotox_id');
            $table->index('user_id', 'idx_ecotox_cred_evaluation_sub_user_id');
        });

        Schema::create('ecotox_cred_score_options', function (Blueprint $table): void {
            $table->id();
            $table->smallInteger('score');
            $table->string('score_name');
            $table->decimal('score_point', 2, 1);
            $table->timestamps();
            $table->softDeletes();

            $table->unique('score', 'uq_ecotox_cred_score_options_score');
        });

        Schema::table('ecotox_cred_evaluation_final', function (Blueprint $table): void {
            $table->softDeletes();
            $table->unique(['ecotox_id', 'user_id'], 'uq_ecotox_cred_evaluation_final_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ecotox_cred_evaluation_final', function (Blueprint $table): void {
            $table->dropUnique('uq_ecotox_cred_evaluation_final_key');
            $table->dropSoftDeletes();
        });

        Schema::dropIfExists('ecotox_cred_score_options');
        Schema::dropIfExists('ecotox_cred_evaluation_sub');
        Schema::dropIfExists('ecotox_cred_evaluation_main');
    }
};
