<?php

namespace Tests\Feature;

use App\Models\Trader;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TrackAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $trader = Trader::create(['name' => 'Ali', 'type' => 'trader', 'phone' => '07501111111']);
        Vehicle::create(['stock_no' => 'A-1', 'vin' => '4T1BF1FK5GU111111', 'make' => 'Toyota', 'model' => 'Camry', 'status' => 'purchased', 'trader_id' => $trader->id]);
        Vehicle::create(['stock_no' => 'A-2', 'vin' => '5NPE24AF1FH222222', 'make' => 'Hyundai', 'model' => 'Sonata', 'status' => 'purchased']);
    }

    private function addAdmins(array $phones): void
    {
        $this->actingAs(User::factory()->create())
            ->put('/settings/tracking-admins', ['phones' => $phones])
            ->assertSessionHasNoErrors();
        auth()->logout();
    }

    public function test_an_admin_phone_can_find_any_car(): void
    {
        $this->addAdmins(['0750 999 9999', '+964 770 888 8888']);

        $this->post('/track', ['phone' => '7708888888', 'query' => '5NPE24AF1FH222222'])
            ->assertInertia(fn ($page) => $page->where('admin', true)->has('vehicles', 1)->where('vehicles.0.vin', '5NPE24AF1FH222222'));
    }

    public function test_an_admin_sees_the_latest_cars_before_searching(): void
    {
        $this->addAdmins(['07509999999']);

        $this->post('/track', ['phone' => '7509999999'])
            ->assertInertia(fn ($page) => $page->where('admin', true)->where('notFound', false)->has('vehicles', 2));
    }

    public function test_a_trader_cannot_search_other_cars(): void
    {
        $this->post('/track', ['phone' => '7501111111', 'query' => '5NPE24AF1FH222222'])
            ->assertInertia(fn ($page) => $page->where('admin', false)->has('vehicles', 1)->where('vehicles.0.vin', '4T1BF1FK5GU111111'));
    }

    public function test_an_invalid_admin_phone_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->put('/settings/tracking-admins', ['phones' => ['12']])
            ->assertSessionHasErrors('phones.0');
    }
}
