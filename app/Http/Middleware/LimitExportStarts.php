<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Backend\ExportLimiter;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses to start an export when the user is over the limits of ExportLimiter. An allowed request counts against the
 * hourly quota only when the controller did not reject it (no error flash or validation errors). Export starts of one
 * user run one at a time, so parallel requests cannot all pass the check before any export exists.
 */
class LimitExportStarts
{
    public const LOCK_SECONDS = 30;

    public const LOCK_WAIT_SECONDS = 10;

    public function __construct(private readonly ExportLimiter $limiter) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($this->limiter->isExempt($user)) {
            return $next($request);
        }

        try {
            return Cache::lock('export-start:'.$user->id, self::LOCK_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, fn (): Response => $this->limited($request, $next));
        } catch (LockTimeoutException) {
            return $this->refuse($request, 'Another export of yours is being started. Please try again in a moment.');
        }
    }

    private function limited(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $message = $this->limiter->check($user);

        if ($message !== null) {
            return $this->refuse($request, $message);
        }

        $response = $next($request);

        $flashed = $request->hasSession() ? (array) $request->session()->get('_flash.new', []) : [];
        $rejected = $response->getStatusCode() >= 400 || array_intersect(['error', 'errors'], $flashed) !== [];

        if (! $rejected) {
            $this->limiter->hit($user);
        }

        return $response;
    }

    private function refuse(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 429);
        }

        return back()->with('error', $message);
    }
}
