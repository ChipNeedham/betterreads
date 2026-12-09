<?php

namespace App\Services\Goodreads;

use Dom\Element;
use Dom\HTMLDocument;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Reads and writes Goodreads through the endpoints mapped in the "Goodreads endpoint map":
 * the public AppSync GraphQL API, Next.js book pages, and the legacy Rails HTML pages.
 * Call asUser() with a member's Goodreads cookies for signed-in reads and writes.
 */
class GoodreadsClient
{
    private const BOOK_FIELDS = 'id legacyId title titleComplete description imageUrl webUrl
        details { isbn isbn13 asin numPages publicationTime publisher format language { name } }
        primaryContributorEdge { role node { id legacyId name webUrl } }
        secondaryContributorEdges { role node { id legacyId name webUrl } }
        bookSeries { userPosition series { id title webUrl } }
        bookGenres { genre { name } }
        work { id legacyId details { originalTitle publicationTime } stats { averageRating ratingsCount textReviewsCount ratingsCountDist } }';

    public function __construct(private ?string $cookies = null) {}

    /**
     * A client that sends one member's Goodreads session cookies.
     */
    public function asUser(string $cookies): self
    {
        return new self($cookies);
    }

    /**
     * @return array<string, mixed>
     */
    public function book(int $legacyId): array
    {
        return $this->graphql('query($id: ID!) { getBook(id: $id) { '.self::BOOK_FIELDS.' } }', [
            'id' => $this->bookUri($legacyId),
        ])['getBook'] ?? throw new GoodreadsException('Book not found.', 404);
    }

    public function bookIdForIsbn(string $isbn): int
    {
        $location = $this->http()->withoutRedirecting()->get('/book/isbn/'.urlencode($isbn))->header('Location');

        if (! preg_match('#/book/show/(\d+)#', $location, $match)) {
            throw new GoodreadsException('No book with that ISBN.', 404);
        }

        return (int) $match[1];
    }

    /**
     * @return array{items: list<array<string, mixed>>, page: int, has_more: bool}
     */
    public function search(string $query, int $page = 1): array
    {
        $html = $this->html('/search', ['q' => $query, 'search_type' => 'books', 'page' => $page]);

        return $this->bookRows($html, $page);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function suggestions(string $query): array
    {
        $data = $this->graphql('query($q: String!) { getSearchSuggestions(query: $q) { edges { ... on SearchBookEdge { node {
            id legacyId title imageUrl webUrl primaryContributorEdge { node { name } } } } } } }', ['q' => $query]);

        return array_column($data['getSearchSuggestions']['edges'] ?? [], 'node');
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, next: ?string}
     */
    public function reviews(int $legacyBookId, ?string $after = null, int $limit = 20): array
    {
        $data = $this->graphql('query($f: BookReviewsFilterInput!, $p: PaginationInput) { getReviews(filters: $f, pagination: $p) {
            totalCount pageInfo { nextPageToken }
            edges { node { id rating text spoilerStatus likeCount commentCount createdAt updatedAt
                creator { id legacyId name webUrl imageUrlSquare }
                shelving { shelf { name } taggings { tag { name } } } } } } }', [
            'f' => ['resourceType' => 'WORK', 'resourceId' => $this->workUri($legacyBookId)],
            'p' => ['limit' => $limit, 'after' => $after],
        ])['getReviews'];

        return $this->connection($data);
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, next: ?string}
     */
    public function editions(int $legacyBookId, ?string $after = null, int $limit = 20): array
    {
        $data = $this->graphql('query($id: ID!, $p: PaginationInput) { getEditions(id: $id, pagination: $p) {
            totalCount pageInfo { nextPageToken }
            edges { node { id legacyId title imageUrl webUrl details { format publisher publicationTime isbn13 language { name } } } } } }', [
            'id' => $this->workUri($legacyBookId),
            'p' => ['limit' => $limit, 'after' => $after],
        ])['getEditions'];

        return $this->connection($data);
    }

    /**
     * @return array{items: list<array<string, mixed>>, page: int, has_more: bool}
     */
    public function authorBooks(int $legacyAuthorId, int $page = 1): array
    {
        return $this->bookRows($this->html("/author/list/{$legacyAuthorId}", ['page' => $page]), $page);
    }

    /**
     * Books on one of a user's shelves. Goodreads only serves this to signed-in visitors.
     *
     * @return array{items: list<array<string, mixed>>, page: int, has_more: bool}
     */
    public function shelf(int $legacyUserId, string $shelf, int $page = 1): array
    {
        $document = $this->html("/review/list/{$legacyUserId}", ['shelf' => $shelf, 'per_page' => 100, 'page' => $page]);
        $items = [];

        foreach ($document->querySelectorAll('tr.bookalike.review') as $row) {
            $cell = fn (string $field): ?string => $this->text($row->querySelector("td.field.{$field} .value"));
            $stars = 0.0;

            foreach ($row->querySelectorAll('td.field.rating .readOnlyStar') as $star) {
                $stars += ['full' => 1, 'threeQuarter' => 0.75, 'half' => 0.5, 'quarter' => 0.25][Str::after($star->className, 'readOnlyStar ')] ?? 0;
            }

            $bookLink = $row->querySelector('td.field.title a')?->getAttribute('href') ?? '';

            $items[] = [
                'review_id' => (int) Str::after($row->id, 'review_'),
                'book_id' => (int) Str::match('#/book/show/(\d+)#', $bookLink),
                'title' => $row->querySelector('td.field.title a')?->getAttribute('title') ?? $cell('title'),
                'author' => $cell('author'),
                'isbn13' => $cell('isbn13') ?: null,
                'num_pages' => (int) $cell('num_pages') ?: null,
                'average_rating' => (float) $cell('avg_rating'),
                'rating' => $stars ?: null,
                'date_started' => $this->date($cell('date_started')),
                'date_read' => $this->date($cell('date_read')),
                'date_added' => $this->date($cell('date_added')),
                'cover_url' => $row->querySelector('td.field.cover img')?->getAttribute('src'),
            ];
        }

        return ['items' => $items, 'page' => $page, 'has_more' => $document->querySelector('a.next_page') !== null];
    }

    /**
     * The signed-in member's Goodreads profile, read from their session JWT.
     *
     * @return array{legacy_id: int, profile_uri: string, name: string, shelves: list<array{name: string, displayName: string}>}
     */
    public function viewer(): array
    {
        $user = $this->graphql('query { getUser { id legacyId name shelvesAndTags { shelves { name displayName } } } }')['getUser'];

        return [
            'legacy_id' => (int) $user['legacyId'],
            'profile_uri' => $user['id'],
            'name' => $user['name'],
            'shelves' => $user['shelvesAndTags']['shelves'] ?? [],
        ];
    }

    /**
     * The signed-in member's shelf, tags, and rating for one book, or null when it is not shelved.
     *
     * @return array<string, mixed>|null
     */
    public function viewerShelving(int $legacyBookId): ?array
    {
        return $this->graphql('query($id: ID!) { getBook(id: $id) { viewerShelving {
            shelf { name displayName } taggings { tag { name } } review { id rating } } } }', [
            'id' => $this->bookUri($legacyBookId),
        ])['getBook']['viewerShelving'];
    }

    public function shelveBook(int $legacyBookId, string $shelf): void
    {
        $this->graphql('mutation($input: ShelveBookInput!) { shelveBook(input: $input) { shelving { id } } }', [
            'input' => ['id' => $this->bookUri($legacyBookId), 'shelfName' => $shelf],
        ]);
    }

    public function unshelveBook(int $legacyBookId): void
    {
        $this->graphql('mutation($input: UnshelveBookInput!) { unshelveBook(input: $input) { isSuccessful } }', [
            'input' => ['id' => $this->bookUri($legacyBookId)],
        ]);
    }

    public function rateBook(int $legacyBookId, int $rating): void
    {
        $this->graphql('mutation($input: RateBookInput!) { rateBook(input: $input) { review { id } } }', [
            'input' => ['id' => $this->bookUri($legacyBookId), 'rating' => $rating],
        ]);
    }

    public function unrateBook(int $legacyBookId): void
    {
        $this->graphql('mutation($input: UnrateBookInput!) { unrateBook(input: $input) { review { id } } }', [
            'input' => ['id' => $this->bookUri($legacyBookId)],
        ]);
    }

    /**
     * @param  list<string>  $add
     * @param  list<string>  $remove
     * @return list<string>
     */
    public function tagBook(int $legacyBookId, array $add, array $remove = []): array
    {
        $data = $this->graphql('mutation($input: TagBookInput!) { tagBook(input: $input) { taggings { tag { name } } } }', [
            'input' => ['id' => $this->bookUri($legacyBookId), 'tagsToApply' => $add, 'tagsToRemove' => $remove],
        ]);

        return array_values(array_map(fn (array $tagging) => $tagging['tag']['name'], $data['tagBook']['taggings'] ?? []));
    }

    /**
     * A short-lived (300 s) AppSync JWT for this session, cached for four minutes.
     */
    public function jwt(): string
    {
        $this->cookies ?? throw GoodreadsException::notConnected();

        return Cache::remember('goodreads:jwt:'.hash('sha256', $this->cookies), 240, function (): string {
            $response = $this->http()->withoutRedirecting()->get('/authenticate');
            $token = trim($response->body());

            if (! $response->ok() || substr_count($token, '.') !== 2) {
                throw GoodreadsException::sessionExpired();
            }

            return $token;
        });
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    public function graphql(string $query, array $variables = []): array
    {
        $send = fn (): Response => Http::withUserAgent(config('goodreads.user_agent'))
            ->withHeaders($this->cookies ? ['authorization' => $this->jwt()] : ['x-api-key' => $this->apiKey()])
            ->acceptJson()
            ->post(config('goodreads.graphql_url'), ['query' => $query, 'variables' => (object) $variables]);

        $response = $send();

        if ($response->status() === 401) {
            $this->cookies
                ? Cache::forget('goodreads:jwt:'.hash('sha256', $this->cookies))
                : Cache::forget('goodreads:api_key');
            $response = $send();
        }

        $errors = $response->json('errors') ?? [];

        if ($response->failed() || ($errors && $response->json('data') === null)) {
            throw new GoodreadsException('Goodreads GraphQL error: '.($errors[0]['message'] ?? $response->status()), 502);
        }

        return $response->json('data');
    }

    private function apiKey(): string
    {
        return Cache::remember('goodreads:api_key', now()->addDay(),
            fn (): string => $this->nextData(config('goodreads.key_source_path'))['props']['pageProps']['apiKey']);
    }

    private function bookUri(int $legacyId): string
    {
        return $this->bookIds($legacyId)['book'];
    }

    private function workUri(int $legacyBookId): string
    {
        return $this->bookIds($legacyBookId)['work'];
    }

    /**
     * Maps a legacy book ID to its GraphQL book and work URIs. Direct getBookByLegacyId calls are
     * blocked by Goodreads' WAF, so this reads the Apollo cache embedded in the book page instead.
     *
     * @return array{book: string, work: string}
     */
    private function bookIds(int $legacyId): array
    {
        return Cache::rememberForever("goodreads:book_ids:{$legacyId}", function () use ($legacyId): array {
            $state = $this->nextData("/book/show/{$legacyId}")['props']['pageProps']['apolloState'] ?? [];
            $book = $state['ROOT_QUERY']["getBookByLegacyId({\"legacyId\":\"{$legacyId}\"})"]['__ref'] ?? null;

            if (! $book) {
                throw new GoodreadsException('Book not found.', 404);
            }

            return ['book' => Str::after($book, 'Book:'), 'work' => Str::after($state[$book]['work']['__ref'], 'Work:')];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function nextData(string $path): array
    {
        $script = $this->html($path)->getElementById('__NEXT_DATA__');

        return json_decode($script->textContent ?? 'null', true) ?? throw new GoodreadsException('Goodreads page not found.', 404);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function html(string $path, array $query = []): HTMLDocument
    {
        $response = $this->http()->get($path, $query);

        $signInRedirect = str_contains((string) $response->effectiveUri()?->getPath(), '/user/sign_in')
            || ($response->redirect() && str_contains((string) $response->header('Location'), '/user/sign_in'));

        if ($signInRedirect) {
            throw $this->cookies ? GoodreadsException::sessionExpired() : GoodreadsException::notConnected();
        }

        if ($response->status() === 202 || $response->status() === 403) {
            throw new GoodreadsException('Goodreads blocked the request (bot protection). Try again later.', 503);
        }

        if ($response->status() === 404) {
            throw new GoodreadsException('Goodreads page not found.', 404);
        }

        return HTMLDocument::createFromString($response->body(), LIBXML_NOERROR);
    }

    private function http(): PendingRequest
    {
        $cookies = [];

        foreach (explode(';', $this->cookies ?? '') as $pair) {
            if (str_contains($pair, '=')) {
                [$name, $value] = explode('=', trim($pair), 2);
                $cookies[$name] = $value;
            }
        }

        return Http::baseUrl(config('goodreads.base_url'))
            ->withUserAgent(config('goodreads.user_agent'))
            ->withOptions(['cookies' => CookieJar::fromArray($cookies, 'goodreads.com')])
            ->timeout(20);
    }

    /**
     * Parses the schema.org book rows shared by /search and /author/list.
     *
     * @return array{items: list<array<string, mixed>>, page: int, has_more: bool}
     */
    private function bookRows(HTMLDocument $document, int $page): array
    {
        $items = [];

        foreach ($document->querySelectorAll('tr[itemscope][itemtype$="schema.org/Book"]') as $row) {
            $meta = $this->text($row->querySelector('span.greyText.smallText')) ?? '';
            $author = $row->querySelector('a.authorName');

            $items[] = [
                'book_id' => (int) Str::match('#/book/show/(\d+)#', $row->querySelector('a.bookTitle')?->getAttribute('href') ?? ''),
                'title' => $this->text($row->querySelector('a.bookTitle')),
                'author' => $this->text($author),
                'author_id' => (int) Str::match('#/author/show/(\d+)#', $author?->getAttribute('href') ?? '') ?: null,
                'average_rating' => (float) Str::match('/([\d.]+) avg rating/', $meta),
                'ratings_count' => (int) str_replace(',', '', Str::match('/([\d,]+) ratings?/', $meta)),
                'published_year' => (int) Str::match('/published\s+(-?\d+)/', $meta) ?: null,
                'editions_count' => (int) str_replace(',', '', Str::match('/([\d,]+) editions?/', $meta)) ?: null,
                'cover_url' => $row->querySelector('img.bookCover')?->getAttribute('src'),
            ];
        }

        foreach ($document->querySelectorAll('ul[data-testid="book-list-item"] > li') as $card) {
            $stats = $this->text($card->querySelector('[data-testid="book-item-stats"] > span')) ?? '';
            $author = $card->querySelector('[data-testid="book-item-contributors"] a');
            $item = $card->querySelector('[data-testid^="book-item-kca://"]');

            $items[] = [
                'book_id' => (int) Str::match('#/book/show/(\d+)#', $card->querySelector('[data-testid="book-item-title"] a')?->getAttribute('href') ?? ''),
                'book_uri' => $item ? Str::after($item->getAttribute('data-testid'), 'book-item-') : null,
                'title' => $this->text($card->querySelector('[data-testid="book-item-title"]')),
                'author' => $this->text($author),
                'author_id' => (int) Str::match('#/author/show/(\d+)#', $author?->getAttribute('href') ?? '') ?: null,
                'series' => $this->text($card->querySelector('[data-testid="book-item-series"]')),
                'average_rating' => (float) Str::match('/rating of ([\d.]+)/', $stats),
                'ratings_count' => $this->approximateCount(Str::match('/([\d.,]+(?: thousand| million)?) ratings?/', $stats)),
                'published_year' => (int) Str::match('/(-?\d+)/', $this->text($card->querySelector('[data-testid="book-item-publication-year"]')) ?? '') ?: null,
                'editions_count' => (int) $this->text($card->querySelector('[data-testid="book-item-editions-count"]')) ?: null,
                'cover_url' => $card->querySelector('img[data-testid="responsive-image"]')?->getAttribute('src'),
            ];
        }

        $hasMore = $document->querySelector('a.next_page, a[data-testid="pagination-next-link"]') !== null;

        return ['items' => $items, 'page' => $page, 'has_more' => $hasMore];
    }

    /**
     * Turns "16.6 thousand" (the new search page rounds counts) or "1,737,236" into an integer.
     */
    private function approximateCount(string $value): int
    {
        $multiplier = str_contains($value, 'million') ? 1_000_000 : (str_contains($value, 'thousand') ? 1_000 : 1);

        return (int) round((float) str_replace(',', '', $value) * $multiplier);
    }

    /**
     * @param  array{totalCount?: int, pageInfo?: array{nextPageToken?: ?string}, edges?: list<array{node: array<string, mixed>}>}  $connection
     * @return array{items: list<array<string, mixed>>, total: int, next: ?string}
     */
    private function connection(array $connection): array
    {
        return [
            'items' => array_column($connection['edges'] ?? [], 'node'),
            'total' => $connection['totalCount'] ?? 0,
            'next' => $connection['pageInfo']['nextPageToken'] ?? null,
        ];
    }

    private function text(?Element $element): ?string
    {
        $text = $element ? trim(preg_replace('/\s+/u', ' ', $element->textContent)) : '';

        return $text === '' ? null : $text;
    }

    private function date(?string $value): ?string
    {
        $timestamp = $value ? strtotime($value) : false;

        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }
}
