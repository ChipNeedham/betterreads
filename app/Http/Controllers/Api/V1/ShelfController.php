<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShelfController extends Controller
{
    /**
     * Books on a Goodreads user's shelf, 100 per page. Use `me` for your own. Needs a connected Goodreads account.
     */
    public function show(Request $request, string $goodreadsUser, string $shelf): JsonResponse
    {
        $validated = $request->validate(['page' => ['integer', 'min:1', 'max:500']]);
        $user = $request->user();
        $goodreadsUserId = $goodreadsUser === 'me' ? (int) $user->goodreads_user_id : (int) $goodreadsUser;

        return response()->json($user->signedInGoodreads()->shelf($goodreadsUserId, $shelf, $validated['page'] ?? 1));
    }
}
