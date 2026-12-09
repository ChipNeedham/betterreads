<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CheckGoodreadsSessionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_sessions_are_reverified_and_rejected_ones_are_flagged_as_expired(): void
    {
        $this->travelTo(now()->subDays(3));
        $live = User::factory()->create(['goodreads_cookies' => 'at-main=live; ubid-main=1', 'goodreads_verified_at' => now(), 'goodreads_expired_at' => now()]);
        $dead = User::factory()->create(['goodreads_cookies' => 'at-main=dead; ubid-main=1', 'goodreads_verified_at' => now()]);
        $outage = User::factory()->create(['goodreads_cookies' => 'at-main=outage; ubid-main=1', 'goodreads_verified_at' => now()]);
        $disconnected = User::factory()->create();
        $this->travelBack();

        Http::fake([
            'www.goodreads.com/authenticate' => fn (Request $request) => match (true) {
                str_contains($request->header('cookie')[0], 'at-main=live') => Http::response('a.b.c'),
                str_contains($request->header('cookie')[0], 'at-main=outage') => Http::response('', 503),
                default => Http::response('', 401),
            },
            '*.appsync-api.*' => Http::response(['data' => ['getUser' => ['id' => 'kca://profile:goodreads/A1', 'legacyId' => 7, 'name' => 'Live', 'shelvesAndTags' => ['shelves' => []]]]]),
        ]);

        $this->artisan('goodreads:check-sessions')->assertSuccessful();

        $this->assertNull($live->fresh()->goodreads_expired_at);
        $this->assertTrue($live->fresh()->goodreads_verified_at->isToday());
        $this->assertNotNull($dead->fresh()->goodreads_expired_at);
        $this->assertTrue($outage->fresh()->goodreads_verified_at->lt(now()->subDay()));
        Http::assertSentCount(4);

        Sanctum::actingAs($dead->fresh());
        $this->getJson('/api/v1/goodreads')->assertJson(['connected' => true, 'expired' => true]);
        $this->assertNull($disconnected->fresh()->goodreads_expired_at);
    }
}
