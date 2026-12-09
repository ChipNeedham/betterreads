<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\GetBookReviewsTool;
use App\Mcp\Tools\GetBookTool;
use App\Mcp\Tools\GetShelfTool;
use App\Mcp\Tools\SearchBooksTool;
use App\Mcp\Tools\UpdateShelvingTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Betterreads')]
#[Version('0.1.0')]
#[Instructions('Unofficial Goodreads access. Find books with search-books, then use the numeric book_id with the other tools. Shelf reads and update-shelving act on the signed-in member\'s own Goodreads account; ask before changing shelves, ratings, or tags.')]
class GoodreadsServer extends Server
{
    protected array $tools = [
        SearchBooksTool::class,
        GetBookTool::class,
        GetBookReviewsTool::class,
        GetShelfTool::class,
        UpdateShelvingTool::class,
    ];

    protected array $resources = [
        //
    ];

    protected array $prompts = [
        //
    ];
}
