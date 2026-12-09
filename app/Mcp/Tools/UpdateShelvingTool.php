<?php

namespace App\Mcp\Tools;

use App\Services\Goodreads\GoodreadsException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Name('update-shelving')]
#[Title('Update shelving')]
#[Description('Change your own Goodreads shelf, rating, or tags for one book. This writes to your Goodreads account, so confirm with the user first. Send only the fields that should change; rating 0 removes the rating, and remove=true takes the book off all shelves.')]
class UpdateShelvingTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'min:1'],
            'shelf' => ['sometimes', 'string', 'max:100'],
            'rating' => ['sometimes', 'integer', 'between:0,5'],
            'add_tags' => ['sometimes', 'array'],
            'add_tags.*' => ['string', 'max:100'],
            'remove_tags' => ['sometimes', 'array'],
            'remove_tags.*' => ['string', 'max:100'],
            'remove' => ['sometimes', 'boolean'],
        ]);
        $book = $validated['book_id'];

        try {
            $goodreads = $request->user()->signedInGoodreads();

            if ($validated['remove'] ?? false) {
                $goodreads->unshelveBook($book);

                return Response::json(['shelving' => null]);
            }

            if (isset($validated['shelf'])) {
                $goodreads->shelveBook($book, $validated['shelf']);
            }

            if (isset($validated['rating'])) {
                $validated['rating'] === 0 ? $goodreads->unrateBook($book) : $goodreads->rateBook($book, $validated['rating']);
            }

            if (isset($validated['add_tags']) || isset($validated['remove_tags'])) {
                $goodreads->tagBook($book, $validated['add_tags'] ?? [], $validated['remove_tags'] ?? []);
            }

            return Response::json(['shelving' => $goodreads->viewerShelving($book)]);
        } catch (GoodreadsException $e) {
            return Response::error($e->getMessage());
        }
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'book_id' => $schema->integer()->description('Goodreads book ID.')->required(),
            'shelf' => $schema->string()->description('Shelf to put the book on, such as to-read, currently-reading, or read.'),
            'rating' => $schema->integer()->description('Stars from 1 to 5, or 0 to remove your rating.'),
            'add_tags' => $schema->array()->items($schema->string())->description('Custom shelves (tags) to add.'),
            'remove_tags' => $schema->array()->items($schema->string())->description('Custom shelves (tags) to remove.'),
            'remove' => $schema->boolean()->description('Take the book off all your shelves.'),
        ];
    }
}
