<?php

namespace Tests\Feature;

use App\Mcp\Servers\GoodreadsServer;
use App\Mcp\Tools\GetShelfTool;
use App\Mcp\Tools\UpdateShelvingTool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoodreadsMcpTest extends TestCase
{
    use RefreshDatabase;

    public function test_mcp_endpoint_requires_a_token(): void
    {
        $this->post('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'text/event-stream'])->assertUnauthorized();
    }

    public function test_write_tool_reports_an_error_when_goodreads_is_not_connected(): void
    {
        Http::fake();

        GoodreadsServer::actingAs(User::factory()->create())
            ->tool(UpdateShelvingTool::class, ['book_id' => 123, 'shelf' => 'read'])
            ->assertHasErrors(['Connect your Goodreads account first.']);

        Http::assertNothingSent();
    }

    public function test_shelf_tool_reads_the_members_own_shelf_by_default(): void
    {
        Http::fake(['www.goodreads.com/review/list/*' => Http::response('<table><tr id="review_5" class="bookalike review">
            <td class="field title"><div class="value"><a title="Dune" href="/book/show/44767458-dune">Dune</a></div></td></tr></table>')]);

        $user = User::factory()->create(['goodreads_cookies' => 'at-main=a; ubid-main=b', 'goodreads_user_id' => 777]);

        GoodreadsServer::actingAs($user)
            ->tool(GetShelfTool::class, ['shelf' => 'to-read'])
            ->assertOk()
            ->assertSee('"title":"Dune"');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/review/list/777?shelf=to-read'));
    }
}
