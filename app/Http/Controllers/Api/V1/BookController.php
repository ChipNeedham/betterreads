<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookController extends Controller
{
    /**
     * A book by its Goodreads ID (the number in /book/show/{id}).
     */
    public function show(Request $request, int $book): JsonResponse
    {
        return response()->json($request->user()->goodreads()->book($book));
    }

    /**
     * Redirect an ISBN to the matching book.
     */
    public function isbn(Request $request, string $isbn): JsonResponse
    {
        $id = $request->user()->goodreads()->bookIdForIsbn($isbn);

        return response()->json(['book_id' => $id, 'url' => route('api.v1.books.show', $id)]);
    }

    /**
     * Community reviews of the book's work. Pass `after` from `next` to page.
     */
    public function reviews(Request $request, int $book): JsonResponse
    {
        $validated = $request->validate(['after' => ['nullable', 'string'], 'limit' => ['integer', 'min:1', 'max:50']]);

        return response()->json($request->user()->goodreads()->reviews($book, $validated['after'] ?? null, $validated['limit'] ?? 20));
    }

    /**
     * Editions of the book's work. Pass `after` from `next` to page.
     */
    public function editions(Request $request, int $book): JsonResponse
    {
        $validated = $request->validate(['after' => ['nullable', 'string'], 'limit' => ['integer', 'min:1', 'max:50']]);

        return response()->json($request->user()->goodreads()->editions($book, $validated['after'] ?? null, $validated['limit'] ?? 20));
    }
}
