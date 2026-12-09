<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTokensTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_created_token_is_shown_once_and_works_for_the_api(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('api-tokens.store'), ['name' => 'Claude Desktop'])->assertRedirect(route('dashboard'));

        $token = session('new_token');
        $this->assertNotNull($token);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('newToken', $token)
            ->where('tokens.0.name', 'Claude Desktop'));

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/goodreads')->assertOk();
    }

    public function test_members_can_only_revoke_their_own_tokens(): void
    {
        $owner = User::factory()->create();
        $ownerToken = $owner->createToken('owner')->accessToken;

        $this->actingAs(User::factory()->create())->delete(route('api-tokens.destroy', $ownerToken->id));
        $this->assertSame(1, $owner->tokens()->count());

        $this->actingAs($owner)->delete(route('api-tokens.destroy', $ownerToken->id));
        $this->assertSame(0, $owner->tokens()->count());
    }

    public function test_connecting_goodreads_with_bad_cookies_shows_a_form_error(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->put(route('goodreads-connection.update'), ['cookies' => 'session-id=1'])
            ->assertSessionHasErrors('cookies');

        Http::assertNothingSent();
    }
}
