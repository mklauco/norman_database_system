<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<int, string> legacy comments of the added PNEC values */
    private const VALUE_COMMENTS = [
        9 => 'Lowest PNEC Biota (mammals - liver) [ug/kg ww]',
        10 => 'Lowest PNEC Biota (mammals - muscle) [ug/kg ww]',
        11 => 'Lowest PNEC Biota (mammals - whole body) [ug/kg ww]',
        12 => 'Lowest PNEC Soil [µg/kg dw]',
        13 => 'Lowest PNEC Biota (birds - liver) [µg/kg ww]',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ecotox_lowest_pnec', function (Blueprint $table): void {
            foreach (self::VALUE_COMMENTS as $number => $comment) {
                $table->double('lowest_pnec_value_'.$number)->nullable()->comment($comment);
            }
            for ($number = 1; $number <= 13; $number++) {
                $table->unsignedTinyInteger('lowest_exp_pred_'.$number)->default(0)->comment('1 - exp, 2 - pred, 0 - no value');
            }
            for ($number = 1; $number <= 13; $number++) {
                $table->dateTime('lowest_date_'.$number)->nullable();
            }
            $table->softDeletes();
            $table->unique('sus_id', 'uq_ecotox_lowest_pnec_sus_id');
            $table->index('substance_id', 'idx_ecotox_lowest_pnec_substance_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ecotox_lowest_pnec', function (Blueprint $table): void {
            $table->dropUnique('uq_ecotox_lowest_pnec_sus_id');
            $table->dropIndex('idx_ecotox_lowest_pnec_substance_id');

            $columns = [];
            foreach (array_keys(self::VALUE_COMMENTS) as $number) {
                $columns[] = 'lowest_pnec_value_'.$number;
            }
            for ($number = 1; $number <= 13; $number++) {
                $columns[] = 'lowest_exp_pred_'.$number;
                $columns[] = 'lowest_date_'.$number;
            }
            $table->dropColumn($columns);
            $table->dropSoftDeletes();
        });
    }
};
