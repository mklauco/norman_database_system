<?php

declare(strict_types=1);

namespace App\Services\Backend;

use App\Models\Backend\ExportDownload;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Per-user limits on starting exports: a rolling hourly quota and a cap on unfinished exports.
 * super_admin is exempt.
 */
class ExportLimiter
{
    public const MAX_PER_HOUR = 20;

    public const MAX_UNFINISHED = 5;

    public const UNFINISHED_WINDOW_HOURS = 4;

    private const DECAY_SECONDS = 3600;

    /**
     * Error message when the user may not start another export, null when allowed. Does not count the start.
     */
    public function check(?User $user): ?string
    {
        if ($this->isExempt($user)) {
            return null;
        }

        if ($this->unfinishedCount($user) >= self::MAX_UNFINISHED) {
            return 'You already have '.self::MAX_UNFINISHED.' exports in progress. Please wait until one finishes (see My downloads).';
        }

        $key = $this->key($user);
        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

            return 'You have started '.self::MAX_PER_HOUR.' exports in the last hour. Please try again in '.$minutes.' '.($minutes === 1 ? 'minute' : 'minutes').'.';
        }

        return null;
    }

    /**
     * Guests and super_admin are not limited.
     */
    public function isExempt(?User $user): bool
    {
        return $user === null || $user->hasRole('super_admin');
    }

    /**
     * Counts one export start against the hourly quota.
     */
    public function hit(?User $user): void
    {
        if ($this->isExempt($user)) {
            return;
        }

        RateLimiter::hit($this->key($user), self::DECAY_SECONDS);
    }

    /**
     * Exports of the user not finished yet: recent rows that are queued (waiting for a worker) or processing.
     */
    public function unfinishedCount(User $user): int
    {
        return ExportDownload::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [ExportDownload::STATUS_QUEUED, ExportDownload::STATUS_PROCESSING])
            ->where('created_at', '>=', now()->subHours(self::UNFINISHED_WINDOW_HOURS))
            ->count();
    }

    private function key(User $user): string
    {
        return 'export-starts:'.$user->id;
    }
}
