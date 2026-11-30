<?php

namespace App\Models\Ecotox;

use App\Models\Susdat\Substance;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EcotoxSubstanceDistinctPnec3 extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'ecotox_pnec3_substance_distinct';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'substance_id',
        'sus_id',
        'record_count',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'substance_id' => 'integer',
        'sus_id' => 'integer',
        'record_count' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the substance associated with this record
     */
    public function substance()
    {
        return $this->belongsTo(Substance::class, 'substance_id');
    }

    /**
     * Get all PNEC3 records for this substance
     */
    public function pnec3Records()
    {
        return $this->hasMany(PNEC3::class, 'substance_id', 'substance_id');
    }

    /**
     * Refresh record_count and sus_id of every distinct row from ecotox_pnec3.
     */
    public static function refreshRecordCounts(): int
    {
        return DB::affectingStatement('
            UPDATE ecotox_pnec3_substance_distinct d
            SET record_count = c.cnt,
                sus_id = c.sus_id,
                updated_at = ?
            FROM (
                SELECT substance_id, MIN(sus_id) AS sus_id, COUNT(*) AS cnt
                FROM ecotox_pnec3
                WHERE substance_id IS NOT NULL
                GROUP BY substance_id
            ) c
            WHERE d.substance_id = c.substance_id
        ', [Carbon::now()->toDateTimeString()]);
    }

    /**
     * Add a distinct row for every substance that has PNEC3 records and none yet.
     * Grouped by substance_id only, so one substance is never inserted twice.
     */
    public static function syncNewSubstances(): int
    {
        $now = Carbon::now()->toDateTimeString();

        return DB::affectingStatement('
            INSERT INTO ecotox_pnec3_substance_distinct (substance_id, sus_id, record_count, created_at, updated_at)
            SELECT
                p.substance_id,
                MIN(p.sus_id),
                COUNT(*),
                ?,
                ?
            FROM ecotox_pnec3 p
            WHERE p.substance_id IS NOT NULL
                AND NOT EXISTS (
                    SELECT 1
                    FROM ecotox_pnec3_substance_distinct epsd
                    WHERE epsd.substance_id = p.substance_id
                )
            GROUP BY p.substance_id
        ', [$now, $now]);
    }

    /**
     * Delete distinct rows whose substance has no ecotox_pnec3 row any more.
     */
    public static function removeSubstancesWithoutRecords(): int
    {
        return DB::affectingStatement('
            DELETE FROM ecotox_pnec3_substance_distinct d
            WHERE NOT EXISTS (
                SELECT 1 FROM ecotox_pnec3 p WHERE p.substance_id = d.substance_id
            )
        ');
    }

    /**
     * Alternative sync method using chunked processing for very large datasets
     * Use this if the above method causes memory issues
     */
    public static function syncNewSubstancesChunked($chunkSize = 1000)
    {
        $now = Carbon::now();
        $totalInserted = 0;

        // Get existing substance_ids to avoid duplicates
        $existingIds = static::pluck('substance_id')->toArray();

        // Process in chunks to avoid memory issues
        PNEC3::selectRaw('substance_id, sus_id, COUNT(*) as record_count')
            ->whereNotNull('substance_id')
            ->whereNotIn('substance_id', $existingIds)
            ->groupBy(['substance_id', 'sus_id'])
            ->chunk($chunkSize, function ($substances) use ($now, &$totalInserted) {
                if ($substances->isEmpty()) {
                    return false;
                }

                $data = $substances->map(function ($substance) use ($now) {
                    return [
                        'substance_id' => $substance->substance_id,
                        'sus_id' => $substance->sus_id,
                        'record_count' => $substance->record_count,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                })->toArray();

                // Bulk insert
                DB::table('ecotox_pnec3_substance_distinct')->insert($data);
                $totalInserted += count($data);
            });

        return $totalInserted;
    }

    /**
     * Combined sync and refresh operation
     * This is more efficient than running them separately
     */
    public static function fullSync()
    {
        DB::beginTransaction();

        try {
            // First, add new substances
            $newSubstances = static::syncNewSubstances();

            // Then, refresh counts for existing ones
            $updatedCounts = static::refreshRecordCounts();

            // Also update counts for substances that might have been deleted from PNEC3
            static::whereNotIn('substance_id', function ($query) {
                $query->select('substance_id')
                    ->from('ecotox_pnec3')
                    ->whereNotNull('substance_id');
            })->update(['record_count' => 0]);

            DB::commit();

            return [
                'new_substances' => $newSubstances,
                'updated_counts' => $updatedCounts,
            ];
        } catch (\Exception $e) {
            DB::rollback();
            throw $e;
        }
    }

    /**
     * Get substances with zero records (possibly deleted from PNEC3)
     */
    public function scopeWithZeroRecords($query)
    {
        return $query->where('record_count', 0);
    }

    /**
     * Clean up substances that no longer exist in PNEC3
     */
    public static function cleanupOrphanedSubstances()
    {
        return static::whereNotIn('substance_id', function ($query) {
            $query->select('substance_id')
                ->from('ecotox_pnec3')
                ->whereNotNull('substance_id');
        })->delete();
    }
}
