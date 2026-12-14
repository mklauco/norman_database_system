<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Caps the ?page= query parameter of paginated search results. A deep OFFSET
 * makes PostgreSQL walk millions of rows, so a page beyond the limit, or a
 * value that is not a positive integer, is redirected to the nearest valid page
 * with the rest of the query string untouched and an explanatory notice.
 */
class LimitSearchPage
{
    public const DEFAULT_MAX_PAGE = 500;

    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, int|string $maxPage = self::DEFAULT_MAX_PAGE): Response
    {
        if (! $request->isMethod('GET') || ! $request->query->has('page')) {
            return $next($request);
        }

        $max = max(1, (int) $maxPage);
        $page = $request->query->all()['page'];

        if (! is_string($page) || ! ctype_digit($page)) {
            return $this->redirectToPage($request, 1);
        }

        $trimmed = ltrim($page, '0');

        if ($trimmed === '') {
            return $this->redirectToPage($request, 1);
        }

        if (strlen($trimmed) > 9 || (int) $trimmed > $max) {
            return $this->redirectToPage(
                $request,
                $max,
                sprintf('Only the first %d pages can be browsed. Narrow your search or download the CSV.', $max)
            );
        }

        return $next($request);
    }

    private function redirectToPage(Request $request, int $page, ?string $message = null): Response
    {
        $redirect = redirect()->to($request->fullUrlWithQuery(['page' => $page]));

        return $message === null ? $redirect : $redirect->with('info', $message);
    }
}
