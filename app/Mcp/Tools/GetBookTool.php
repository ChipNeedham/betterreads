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
#[Name('get-book')]
#[Title('Get book')]
#[Description('Get a Goodreads book by its book ID: title, authors, series, genres, ISBNs, page count, publisher, and rating stats.')]
class GetBookTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $validated = $request->validate(['book_id' => ['required', 'integer', 'min:1']]);

        try {
            return Response::json($request->user()->goodreads()->book($validated['book_id']));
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
            'book_id' => $schema->integer()->description('Goodreads book ID, the number in /book/show/{id}.')->required(),
        ];
    }
}
