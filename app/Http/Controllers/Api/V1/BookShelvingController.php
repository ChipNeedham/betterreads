<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Your own shelf, rating, and tags for one book. These write to your Goodreads account.
 */
class BookShelvingController extends Controller
{
    /**
     * Your shelf, rating, and tags for the book, or null when it is not shelved.
     */
    public function show(Request $request, int $book): JsonResponse
    {
        return response()->json(['shelving' => $request->user()->signedInGoodreads()->viewerShelving($book)]);
    }

    /**
     * Shelve, rate, and tag the book. Every field is optional; send only what should change.
     */
    public function update(Request $request, int $book): JsonResponse
    {
        $validated = $request->validate([
            'shelf' => ['sometimes', 'string', 'max:100'],
            'rating' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
            'add_tags' => ['sometimes', 'array'],
            'add_tags.*' => ['string', 'max:100'],
            'remove_tags' => ['sometimes', 'array'],
            'remove_tags.*' => ['string', 'max:100'],
        ]);
        $goodreads = $request->user()->signedInGoodreads();

        if (isset($validated['shelf'])) {
            $goodreads->shelveBook($book, $validated['shelf']);
        }

        if (array_key_exists('rating', $validated)) {
            $validated['rating'] === null ? $goodreads->unrateBook($book) : $goodreads->rateBook($book, $validated['rating']);
        }

        if (isset($validated['add_tags']) || isset($validated['remove_tags'])) {
            $goodreads->tagBook($book, $validated['add_tags'] ?? [], $validated['remove_tags'] ?? []);
        }

        return $this->show($request, $book);
    }

    /**
     * Remove the book from all your shelves.
     */
    public function destroy(Request $request, int $book): JsonResponse
    {
        $request->user()->signedInGoodreads()->unshelveBook($book);

        return response()->json(status: 204);
    }
}
