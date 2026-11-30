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
        Schema::create('ecotox_vote', function (Blueprint $table): void {
            $table->id();
            $table->string('ecotox_id', 30)->nullable()->default(null);
            $table->smallInteger('type_matrix')->nullable()->default(null);
            $table->integer('user_id')->nullable()->default(null);
            $table->string('key_value', 1)->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();

            $table->index('ecotox_id', 'idx_ecotox_vote_ecotox_id');
            $table->index('user_id', 'idx_ecotox_vote_user_id');
        });

        Schema::create('ecotox_vote_add', function (Blueprint $table): void {
            $table->id();
            $table->integer('der_id')->nullable()->default(null);
            $table->string('ecotox_id', 30)->nullable()->default(null);
            $table->string('key_value', 1)->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();

            $table->index('der_id', 'idx_ecotox_vote_add_der_id');
            $table->index('ecotox_id', 'idx_ecotox_vote_add_ecotox_id');
        });

        Schema::create('ecotox_vote_lowest', function (Blueprint $table): void {
            $table->id();
            $table->text('der_id')->nullable()->default(null);
            $table->string('norman_pnec_id', 30)->nullable()->default(null);
            $table->text('lowesta_id')->nullable()->default(null);
            $table->smallInteger('type_matrix')->nullable()->default(null);
            $table->integer('user_id')->nullable()->default(null);
            $table->smallInteger('key_value')->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();

            $table->index('norman_pnec_id', 'idx_ecotox_vote_lowest_norman_pnec_id');
            $table->index('user_id', 'idx_ecotox_vote_lowest_user_id');
        });

        Schema::create('ecotox_vote_lowest_add', function (Blueprint $table): void {
            $table->id();
            $table->integer('lowest_id')->nullable()->default(null);
            $table->text('der_id')->nullable()->default(null);
            $table->text('norman_pnec_id')->nullable()->default(null);
            $table->text('lowesta_id')->nullable()->default(null);
            $table->smallInteger('key_value')->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();

            $table->index('lowest_id', 'idx_ecotox_vote_lowest_add_lowest_id');
        });

        Schema::create('ecotox_lowestpnec_add', function (Blueprint $table): void {
            $table->id();
            $table->integer('lowesta_id')->nullable()->default(null);
            $table->text('lowesta_matrix')->nullable()->default(null);
            $table->integer('sus_id')->nullable()->default(null);
            $table->integer('lowest_id')->nullable()->default(null);
            $table->string('lowesta_pnec_type', 20)->nullable()->default(null);
            $table->tinyText('lowesta_institution')->nullable()->default(null);
            $table->text('lowesta_test_endpoint')->nullable()->default(null);
            $table->text('lowesta_justification')->nullable()->default(null);
            $table->tinyText('lowesta_AF')->nullable()->default(null);
            $table->double('lowesta_pnec_value')->nullable()->default(null);
            $table->tinyText('lowesta_derivation_method')->nullable()->default(null);
            $table->integer('lowesta_editor')->nullable()->default(null);
            $table->smallInteger('lowesta_active')->nullable()->default(null);
            $table->dateTime('lowesta_year')->nullable()->default(null);
            $table->text('base_name')->nullable()->default(null);
            $table->text('base_id')->nullable()->default(null);
            $table->foreignId('substance_id')
                ->nullable()
                ->constrained('susdat_substances')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique('lowesta_id', 'uq_ecotox_lowestpnec_add_lowesta_id');
            $table->index('sus_id', 'idx_ecotox_lowestpnec_add_sus_id');
            $table->index('lowest_id', 'idx_ecotox_lowestpnec_add_lowest_id');
            $table->index('substance_id', 'idx_ecotox_lowestpnec_add_substance_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecotox_lowestpnec_add');
        Schema::dropIfExists('ecotox_vote_lowest_add');
        Schema::dropIfExists('ecotox_vote_lowest');
        Schema::dropIfExists('ecotox_vote_add');
        Schema::dropIfExists('ecotox_vote');
    }
};
