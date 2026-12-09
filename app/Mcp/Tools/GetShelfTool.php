<?php

namespace App\Mcp\Tools;

use App\Models\User;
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
#[Name('get-shelf')]
#[Title('Get shelf')]
#[Description('List the books on a Goodreads shelf (read, to-read, currently-reading, or a custom shelf), 100 per page, with ratings and dates read. Omit user_id for your own shelves. Needs a connected Goodreads account.')]
class GetShelfTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'shelf' => ['required', 'string', 'max:100'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['integer', 'min:1', 'max:500'],
        ]);
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Sign in with an API token first.');
        }

        try {
            return Response::json($user->signedInGoodreads()->shelf(
                $validated['user_id'] ?? (int) $user->goodreads_user_id, $validated['shelf'], $validated['page'] ?? 1,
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
            'shelf' => $schema->string()->description('Shelf name, such as read, to-read, or currently-reading.')->required(),
            'user_id' => $schema->integer()->description('Goodreads user ID, the number in /user/show/{id}. Omit for your own.'),
            'page' => $schema->integer()->description('Page, starting at 1.'),
        ];
    }
}
