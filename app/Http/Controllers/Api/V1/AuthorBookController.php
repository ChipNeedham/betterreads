<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthorBookController extends Controller
{
    /**
     * An author's books, 30 per page.
     */
    public function index(Request $request, int $author): JsonResponse
    {
        $validated = $request->validate(['page' => ['integer', 'min:1', 'max:200']]);

        return response()->json($request->user()->goodreads()->authorBooks($author, $validated['page'] ?? 1));
    }
}
