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
#[Name('search-books')]
#[Title('Search books')]
#[Description('Search Goodreads books by title, author, or ISBN. Returns 20 results per page with Goodreads book IDs.')]
class SearchBooksTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:200'],
            'page' => ['integer', 'min:1', 'max:100'],
        ]);

        try {
            return Response::json($request->user()->goodreads()->search($validated['query'], $validated['page'] ?? 1));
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
            'query' => $schema->string()->description('Search text, such as a title, author, or ISBN.')->required(),
            'page' => $schema->integer()->description('Result page, starting at 1.'),
        ];
    }
}
