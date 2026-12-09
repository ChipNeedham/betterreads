<?php

use App\Mcp\Servers\GoodreadsServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp', GoodreadsServer::class)->middleware(['auth:sanctum', 'throttle:60,1']);
