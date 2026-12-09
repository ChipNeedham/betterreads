<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    /**
     * Search books (20 per page).
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'max:200'],
            'page' => ['integer', 'min:1', 'max:100'],
        ]);

        return response()->json($request->user()->goodreads()->search($validated['q'], $validated['page'] ?? 1));
    }

    /**
     * Top five quick suggestions for a query.
     */
    public function suggestions(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'max:200']]);

        return response()->json(['items' => $request->user()->goodreads()->suggestions($validated['q'])]);
    }
}
