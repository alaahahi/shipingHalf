<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Container;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VehicleContainerNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_vehicles_api_returns_the_container_number(): void
    {
        $container = Container::create(['container_no' => 'TRKU4467035']);
        Vehicle::create(['stock_no' => 'A-1', 'vin' => 'VIN00000000000001', 'make' => 'Toyota', 'model' => 'Camry', 'status' => 'purchased', 'container_id' => $container->id]);
        Vehicle::create(['stock_no' => 'A-2', 'vin' => 'VIN00000000000002', 'make' => 'Toyota', 'model' => 'Camry', 'status' => 'purchased']);

        AppSetting::create(['key' => 'api_token', 'value' => 'test-token']);

        $vehicles = collect($this->withToken('test-token')->getJson('/api/vehicles')->assertOk()->json('vehicles'))->keyBy('stock_no');

        $this->assertSame('TRKU4467035', $vehicles['A-1']['container_no']);
        $this->assertNull($vehicles['A-2']['container_no']);
    }
}
