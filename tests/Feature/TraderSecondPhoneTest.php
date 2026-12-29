<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Trader;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TraderSecondPhoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function trader(array $extra = []): Trader
    {
        return Trader::create(['name' => 'Ali', 'type' => 'trader', 'phone' => '07501111111', 'phone2' => '07702222222'] + $extra);
    }

    private function vehicle(Trader $trader): Vehicle
    {
        return Vehicle::create(['stock_no' => 'A-1', 'vin' => '4T1BF1FK5GU111111', 'make' => 'Toyota', 'model' => 'Camry', 'status' => 'purchased', 'trader_id' => $trader->id]);
    }

    private function fakeWhatsApp(): void
    {
        AppSetting::create(['key' => 'wa_queue_enabled', 'value' => '1']);
        AppSetting::create(['key' => 'wa_queue_base_url', 'value' => 'https://wa.test']);
        AppSetting::create(['key' => 'wa_queue_sender_id', 'value' => '1']);
        Http::fake(['wa.test/*' => Http::response(['data' => ['id' => 'q1']], 200)]);
    }

    public function test_a_second_phone_is_saved_from_the_trader_form(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/traders', ['name' => 'Sami', 'type' => 'trader', 'phone' => '0750 111 1111', 'phone2' => '0770 222 2222'])
            ->assertSessionHasNoErrors();

        $this->assertSame('07702222222', Trader::where('name', 'Sami')->value('phone2'));
    }

    public function test_either_phone_tracks_the_traders_cars(): void
    {
        $this->vehicle($this->trader());

        $this->post('/track', ['phone' => '7702222222'])
            ->assertInertia(fn ($page) => $page->has('vehicles', 1)->where('notFound', false));
    }

    public function test_a_bulk_location_message_goes_to_both_phones(): void
    {
        $this->fakeWhatsApp();
        $trader = $this->trader();
        $vehicle = $this->vehicle($trader);

        $this->actingAs(User::factory()->create())
            ->postJson('/vehicles/bulk-location/notify', ['trader_id' => $trader->id, 'vehicle_ids' => [$vehicle->id]])
            ->assertOk();

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['phone'] === '+9647501111111');
        Http::assertSent(fn ($request) => $request['phone'] === '+9647702222222');
        $this->assertSame(2, $vehicle->messageLogs()->count());
    }

    public function test_a_vehicle_message_goes_to_both_phones(): void
    {
        $this->fakeWhatsApp();
        $vehicle = $this->vehicle($this->trader());

        $this->actingAs(User::factory()->create())
            ->post("/vehicles/{$vehicle->id}/send-message", ['template_type' => 'registration', 'locale' => 'ar'])
            ->assertSessionHasNoErrors();

        Http::assertSentCount(2);
        $this->assertSame(2, $vehicle->messageLogs()->count());
    }
}
