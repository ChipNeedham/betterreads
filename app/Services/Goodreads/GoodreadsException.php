<?php

namespace App\Services\Goodreads;

use RuntimeException;

class GoodreadsException extends RuntimeException
{
    public static function sessionExpired(): self
    {
        return new self('Goodreads session expired. Reconnect your Goodreads cookies.', 401);
    }

    public static function notConnected(): self
    {
        return new self('Connect your Goodreads account first.', 409);
    }
}
