<?php

namespace App\Http\Controllers;

use App\Services\Goodreads\GoodreadsException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the member's Goodreads connection, API tokens, and MCP URL.
     */
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('dashboard', [
            'goodreads' => [
                'connected' => $user->goodreads_cookies !== null,
                'name' => $user->goodreads_name,
                'userId' => $user->goodreads_user_id,
                'verifiedAt' => $user->goodreads_verified_at?->toIso8601String(),
                'expired' => $user->goodreads_expired_at !== null,
            ],
            'tokens' => $user->tokens()->latest()->get(['id', 'name', 'last_used_at', 'created_at']),
            'newToken' => $request->session()->get('new_token'),
            'mcpUrl' => url('/mcp'),
            'docsUrl' => url('/docs/api'),
        ]);
    }

    /**
     * Connect Goodreads with the browser's cookie header. Only at-main and ubid-main are kept.
     */
    public function connectGoodreads(Request $request): RedirectResponse
    {
        $validated = $request->validate(['cookies' => ['required', 'string', 'max:20000']]);

        try {
            $request->user()->connectGoodreads($validated['cookies']);
        } catch (GoodreadsException $e) {
            throw ValidationException::withMessages(['cookies' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Goodreads connected.')]);

        return to_route('dashboard');
    }

    /**
     * Forget the member's Goodreads cookies.
     */
    public function disconnectGoodreads(Request $request): RedirectResponse
    {
        $request->user()->disconnectGoodreads();

        return to_route('dashboard');
    }

    /**
     * Create a personal API token. Its plain text is shown once.
     */
    public function createToken(Request $request): RedirectResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:100']]);

        return to_route('dashboard')->with('new_token', $request->user()->createToken($validated['name'])->plainTextToken);
    }

    /**
     * Revoke one of the member's API tokens.
     */
    public function revokeToken(Request $request, int $token): RedirectResponse
    {
        $request->user()->tokens()->whereKey($token)->delete();

        return to_route('dashboard');
    }
}
