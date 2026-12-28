<?php

declare(strict_types=1);

namespace App\Models\Bioactivity;

use App\Models\Backend\File;
use App\Models\Susdat\Substance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bioactivity extends Model
{
    public function substance(): BelongsTo
    {
        return $this->belongsTo(Substance::class);
    }

    public function dataProtectionStatus(): BelongsTo
    {
        return $this->listValue('list_bioactivity_data_protection_statuses', 'data_protection_status_id', __FUNCTION__);
    }

    public function trustVote(): BelongsTo
    {
        return $this->listValue('list_bioactivity_trust_votes', 'trust_vote_id', __FUNCTION__);
    }

    public function purity(): BelongsTo
    {
        return $this->listValue('list_bioactivity_purities', 'purity_id', __FUNCTION__);
    }

    public function statusCompound(): BelongsTo
    {
        return $this->listValue('list_bioactivity_status_compounds', 'status_compound_id', __FUNCTION__);
    }

    public function assayName(): BelongsTo
    {
        return $this->listValue('list_bioactivity_assay_names', 'assay_name_id', __FUNCTION__);
    }

    public function exposureDurationUnit(): BelongsTo
    {
        return $this->listValue('list_bioactivity_units_of_the_exposure_duration', 'unit_of_the_exposure_duration_id', __FUNCTION__);
    }

    public function endpoint(): BelongsTo
    {
        return $this->listValue('list_bioactivity_endpoints', 'endpoint_id', __FUNCTION__);
    }

    public function effectConcentrationQualifier(): BelongsTo
    {
        return $this->listValue('list_bioactivity_effect_concentration_qualifiers', 'effect_concentration_qualifier_id', __FUNCTION__);
    }

    public function effectConcentrationUnit(): BelongsTo
    {
        return $this->listValue('list_bioactivity_effect_concentration_units', 'effect_concentration_unit_id', __FUNCTION__);
    }

    public function checkForCytotoxicity(): BelongsTo
    {
        return $this->listValue('list_bioactivity_check_for_cytotoxicities', 'check_for_cytotoxicity_id', __FUNCTION__);
    }

    public function statisticalMethodUsed(): BelongsTo
    {
        return $this->listValue('list_bioactivity_statistical_methods_used', 'which_statistical_method_was_used_id', __FUNCTION__);
    }

    public function hitCall(): BelongsTo
    {
        return $this->listValue('list_bioactivity_hit_calls', 'hit_call_id', __FUNCTION__);
    }

    public function protocolUsed(): BelongsTo
    {
        return $this->listValue('list_bioactivity_protocols_used', 'protocol_used_id', __FUNCTION__);
    }

    public function hitCallQuality(): BelongsTo
    {
        return $this->listValue('list_bioactivity_hit_call_qualities', 'hit_call_quality_id', __FUNCTION__);
    }

    private function listValue(string $table, string $foreignKey, string $relation): BelongsTo
    {
        $related = new class extends Model {};
        $related->setTable($table);
        $related->setConnection($this->getConnectionName());

        return new BelongsTo($related->newQuery(), $this, $foreignKey, $related->getKeyName(), $relation);
    }

    /**
     * @return BelongsTo<File, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class, 'file_id');
    }
}
