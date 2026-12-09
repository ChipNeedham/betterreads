<?php

return [
    'base_url' => 'https://www.goodreads.com',
    'graphql_url' => env('GOODREADS_GRAPHQL_URL', 'https://kxbwmqov6jgg3daaamb744ycu4.appsync-api.us-east-1.amazonaws.com/graphql'),
    // Any Next.js book page embeds the public AppSync key in __NEXT_DATA__.
    'key_source_path' => '/book/show/44767458',
    // Goodreads' WAF rejects curl/python user agents and HeadlessChrome.
    'user_agent' => env('GOODREADS_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36'),
];
