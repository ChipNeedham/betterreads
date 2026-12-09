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
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('get-book-reviews')]
#[Title('Get book reviews')]
#[Description('Get community reviews of a Goodreads book, most popular first. Pass the returned `next` value as `after` to get the next page.')]
class GetBookReviewsTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'min:1'],
            'after' => ['nullable', 'string'],
            'limit' => ['integer', 'min:1', 'max:30'],
        ]);

        try {
            return Response::json($request->user()->goodreads()->reviews(
                $validated['book_id'], $validated['after'] ?? null, $validated['limit'] ?? 10,
            ));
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
            'after' => $schema->string()->description('Page token from a previous call\'s `next`.'),
            'limit' => $schema->integer()->description('Reviews per page, 1 to 30. Default 10.'),
        ];
    }
}
