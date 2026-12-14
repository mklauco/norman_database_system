<?php

declare(strict_types=1);

namespace App\Http\Controllers\Empodat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Empodat\StoreSearchTimingRequest;
use App\Models\Backend\QueryLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class SearchTimingController extends Controller
{
    private const MAX_AGE_MINUTES = 15;

    /**
     * Store how long the user waited for the results page (write once).
     */
    public function __invoke(StoreSearchTimingRequest $request, QueryLog $queryLog): Response
    {
        $createdAt = $queryLog->getRawOriginal('created_at');

        if ($queryLog->database_key !== 'empodat'
            || $createdAt === null
            || Carbon::parse($createdAt)->lt(now()->subMinutes(self::MAX_AGE_MINUTES))) {
            return response()->noContent();
        }

        if (! $this->belongsToRequester($queryLog, $request)) {
            return response()->noContent();
        }

        $content = json_decode((string) $queryLog->content, true);
        $content = is_array($content) ? $content : [];

        if (isset($content['dataTime'])) {
            return response()->noContent();
        }

        $content['dataTime'] = $this->format((int) $request->validated('data_ms'));
        $content['pageTime'] = $this->format((int) $request->validated('page_ms'));

        $queryLog->content = json_encode($content);
        $queryLog->save();

        return response()->noContent();
    }

    /**
     * Whether the search was made by the current requester: the same logged-in user,
     * or, for a guest search, the same session.
     */
    private function belongsToRequester(QueryLog $queryLog, Request $request): bool
    {
        if ($queryLog->user_id !== null) {
            return Auth::id() !== null && (int) Auth::id() === (int) $queryLog->user_id;
        }

        if (! $request->hasSession() || $queryLog->session_id === null) {
            return false;
        }

        return hash_equals((string) $queryLog->session_id, $request->session()->getId());
    }

    private function format(int $milliseconds): string
    {
        return number_format($milliseconds / 1000, 2, '.', '').' s';
    }
}
