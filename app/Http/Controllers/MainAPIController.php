<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MainAPIController extends Controller
{
    public const TOKEN_LIFETIME_MONTHS = 12;

    public const MAX_ACTIVE_TOKENS = 5;

    public function index(): View
    {
        $user = User::find(Auth::id());

        return view('backend.dashboard.apiresources.index', [
            'user' => $user,
            'activeTokenCount' => $this->activeTokenCount($user),
            'maxActiveTokens' => self::MAX_ACTIVE_TOKENS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plainTextToken = DB::transaction(function (): ?string {
            $user = User::query()->whereKey(Auth::id())->lockForUpdate()->first();

            if ($this->activeTokenCount($user) >= self::MAX_ACTIVE_TOKENS) {
                return null;
            }

            $tokenName = 'token_'.lcfirst($user->first_name).ucfirst($user->last_name).str_pad((string) ($user->tokens()->count() + 1), 3, '0', STR_PAD_LEFT);

            return $user->createToken($this->convertToAscii($tokenName), ['*'], now()->addMonths(self::TOKEN_LIFETIME_MONTHS))->plainTextToken;
        });

        if ($plainTextToken === null) {
            return redirect()->back()->with(
                'api_token_error',
                'You already have '.self::MAX_ACTIVE_TOKENS.' active API tokens. Delete one before creating a new one.'
            );
        }

        // Only the hash is stored; the plain token is shown once and cannot be recovered later.
        return redirect()->back()->with('new_api_token', $plainTextToken);
    }

    /**
     * Count tokens that have no expiry or have not yet expired.
     */
    private function activeTokenCount(User $user): int
    {
        return $user->tokens()
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->count();
    }

    public function destroy(Request $request)
    {
        $request->validate([
            'token_id' => 'required',
        ]);
        $request->user()->tokens()->where('id', $request->token_id)->delete();

        return redirect()->route('apiresources.index');
    }
}
