<?php

namespace Tests\Feature;

use App\Models\Trader;
use App\Models\User;
use App\Services\TrackingActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TrackingLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Trader::create(['name' => 'Ali', 'type' => 'trader', 'phone' => '07501111111']);
    }

    public function test_a_lookup_is_logged_and_the_log_can_be_emptied(): void
    {
        $this->post('/track', ['phone' => '07501111111'])->assertOk();
        $this->actingAs(User::factory()->create());

        $row = $this->getJson('/settings/tracking-activity?all=1')->assertOk()->json('0');
        $this->assertSame('9647501111111', $row['phone']);

        // A log that grew since it was read is kept.
        $this->deleteJson('/tracking-activity/log', ['phone' => $row['phone'], 'bytes' => $row['bytes'] + 1])->assertStatus(409);
        $this->deleteJson('/tracking-activity/log', ['phone' => $row['phone'], 'bytes' => $row['bytes']])->assertNoContent();

        $this->getJson('/settings/tracking-activity?all=1')->assertExactJson([]);
    }

    public function test_the_log_is_kept_on_the_private_disk(): void
    {
        $this->assertSame(Storage::disk('local')->path('tracking-logs/9647501111111.txt'), app(TrackingActivity::class)->path('9647501111111'));
    }
}
