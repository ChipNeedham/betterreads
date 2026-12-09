<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GoodreadsConnectionController extends Controller
{
    /**
     * Show whether the member's Goodreads account is connected.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'connected' => $user->goodreads_cookies !== null,
            'goodreads_user_id' => $user->goodreads_user_id,
            'goodreads_name' => $user->goodreads_name,
            'verified_at' => $user->goodreads_verified_at,
            'expired' => $user->goodreads_expired_at !== null,
        ]);
    }

    /**
     * Connect a Goodreads account with the browser's cookie header. Only at-main and ubid-main are kept.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['cookies' => ['required', 'string', 'max:20000']]);

        $request->user()->connectGoodreads($validated['cookies']);

        return $this->show($request);
    }

    /**
     * Forget the member's Goodreads cookies.
     */
    public function destroy(Request $request): JsonResponse
    {
        $request->user()->disconnectGoodreads();

        return response()->json(status: 204);
    }
}
