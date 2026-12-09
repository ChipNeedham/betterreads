<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GoodreadsApiTest extends TestCase
{
    use RefreshDatabase;

    private const BOOK_URI = 'kca://book/amzn1.gr.book.v1.test';

    private const WORK_URI = 'kca://work/amzn1.gr.work.v1.test';

    /**
     * @var list<array{headers: array<string, mixed>, query: string, variables: array<string, mixed>}>
     */
    private array $graphqlCalls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $nextData = json_encode(['props' => ['pageProps' => [
            'apiKey' => 'da2-public',
            'apolloState' => [
                'ROOT_QUERY' => ['getBookByLegacyId({"legacyId":"123"})' => ['__ref' => 'Book:'.self::BOOK_URI]],
                'Book:'.self::BOOK_URI => ['work' => ['__ref' => 'Work:'.self::WORK_URI]],
            ],
        ]]]);

        Http::fake([
            'www.goodreads.com/authenticate' => fn (Request $request) => str_contains($request->header('cookie')[0] ?? '', 'at-main=')
                ? Http::response('header.payload.signature')
                : Http::response('', 401),
            'www.goodreads.com/book/show/123' => Http::response('<html><script id="__NEXT_DATA__" type="application/json">'.$nextData.'</script></html>'),
            'www.goodreads.com/review/list/*' => fn (Request $request) => str_contains($request->header('cookie')[0] ?? '', 'at-main=')
                ? Http::response($this->shelfPage())
                : Http::response('', 302, ['Location' => 'https://www.goodreads.com/user/sign_in']),
            '*.appsync-api.*' => function (Request $request) {
                $this->graphqlCalls[] = ['headers' => $request->headers(), 'query' => $request['query'], 'variables' => json_decode($request->body(), true)['variables']];

                return Http::response(['data' => match (true) {
                    str_contains($request['query'], 'getUser') => ['getUser' => ['id' => 'kca://profile:goodreads/A1', 'legacyId' => 777, 'name' => 'Chip', 'shelvesAndTags' => ['shelves' => []]]],
                    str_contains($request['query'], 'viewerShelving') => ['getBook' => ['viewerShelving' => ['shelf' => ['name' => 'read']]]],
                    default => ['ok' => true],
                }]);
            },
        ]);
    }

    public function test_token_is_issued_for_valid_credentials_only(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->postJson('/api/v1/tokens', ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'cli'])->assertUnprocessable();

        $token = $this->postJson('/api/v1/tokens', ['email' => $user->email, 'password' => 'secret-password', 'device_name' => 'cli'])
            ->assertCreated()->json('token');

        $this->withToken($token)->getJson('/api/v1/goodreads')->assertOk()->assertJson(['connected' => false]);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/goodreads', ['Authorization' => ''])->assertUnauthorized();
    }

    public function test_connecting_keeps_only_the_two_sign_in_cookies_and_records_the_viewer(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/goodreads', ['cookies' => 'session-id=1; at-main=Atza|abc=; csm-hit=x; ubid-main=134-1; _session_id2=zz'])
            ->assertOk()
            ->assertJson(['connected' => true, 'goodreads_user_id' => 777, 'goodreads_name' => 'Chip']);

        $this->assertSame('at-main=Atza|abc=; ubid-main=134-1', $user->fresh()->goodreads_cookies);
        $this->assertSame('header.payload.signature', $this->graphqlCalls[0]['headers']['authorization'][0]);
        $this->assertArrayNotHasKey('x-api-key', $this->graphqlCalls[0]['headers']);
    }

    public function test_api_docs_are_public_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->get('/docs/api')->assertOk();
    }

    public function test_connecting_without_at_main_is_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/v1/goodreads', ['cookies' => 'ubid-main=134-1; session-id=1'])->assertUnprocessable();
    }

    public function test_shelf_rows_are_parsed_including_fractional_ratings(): void
    {
        Sanctum::actingAs($this->connectedUser());

        $this->getJson('/api/v1/users/me/shelves/read')
            ->assertOk()
            ->assertJsonPath('has_more', true)
            ->assertJsonPath('items.0.review_id', 9106181143)
            ->assertJsonPath('items.0.book_id', 240187298)
            ->assertJsonPath('items.0.title', 'Dissection of a Murder')
            ->assertJsonPath('items.0.rating', 3.75)
            ->assertJsonPath('items.0.date_read', '2026-11-19')
            ->assertJsonPath('items.0.num_pages', 416)
            ->assertJsonPath('items.1.rating', null);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/review/list/777?'));
    }

    public function test_shelves_need_a_connected_account_and_expired_sessions_return_401(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/users/4686064/shelves/read')->assertStatus(409);

        Sanctum::actingAs($this->connectedUser('ubid-main=only'));
        $this->getJson('/api/v1/users/4686064/shelves/read')->assertUnauthorized();
    }

    public function test_updating_shelving_sends_the_right_mutations_for_the_book(): void
    {
        Sanctum::actingAs($this->connectedUser());

        $this->putJson('/api/v1/books/123/shelving', ['shelf' => 'read', 'rating' => 4])
            ->assertOk()->assertJsonPath('shelving.shelf.name', 'read');
        $this->putJson('/api/v1/books/123/shelving', ['rating' => null])->assertOk();

        $mutations = collect($this->graphqlCalls)->filter(fn (array $call) => str_starts_with($call['query'], 'mutation'))->values();

        $this->assertSame(['shelveBook', 'rateBook', 'unrateBook'], $mutations->map(fn (array $call) => preg_match('/\{ (\w+)\(/', $call['query'], $m) ? $m[1] : null)->all());
        $this->assertSame(['id' => self::BOOK_URI, 'shelfName' => 'read'], $mutations[0]['variables']['input']);
        $this->assertSame(['id' => self::BOOK_URI, 'rating' => 4], $mutations[1]['variables']['input']);
    }

    private function connectedUser(string $cookies = 'at-main=Atza|abc; ubid-main=134-1'): User
    {
        return User::factory()->create(['goodreads_cookies' => $cookies, 'goodreads_user_id' => 777]);
    }

    private function shelfPage(): string
    {
        $star = fn (string $kind) => '<span class="readOnlyStar '.$kind.'"></span>';

        return '<html><body><table>
            <tr id="review_9106181143" class="bookalike review">
                <td class="field title"><div class="value"><a title="Dissection of a Murder" href="/book/show/240187298-dissection">Dissection of a Murder</a></div></td>
                <td class="field num_pages"><div class="value">416 <span>pp</span></div></td>
                <td class="field rating"><div class="value"><span class="readOnlyStars">'.$star('full').$star('full').$star('full').$star('threeQuarter').$star('empty').'</span></div></td>
                <td class="field date_read"><div class="value"><span>Nov 19, 2026</span></div></td>
            </tr>
            <tr id="review_9012015722" class="bookalike review">
                <td class="field title"><div class="value"><a title="Ying Yang Alley" href="/book/show/196387971-ying">Ying Yang Alley</a></div></td>
                <td class="field num_pages"><div class="value"><span>unknown</span></div></td>
                <td class="field rating"><div class="value"><span class="readOnlyStars">'.str_repeat($star('empty'), 5).'</span></div></td>
            </tr>
        </table><a class="next_page" href="?page=2">next</a></body></html>';
    }
}
