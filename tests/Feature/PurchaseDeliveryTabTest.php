<?php

namespace Tests\Feature;

use App\Models\Trader;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseDeliveryTabTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    private function location(string $name): VehicleLocation
    {
        return VehicleLocation::create([
            'name_ar' => $name,
            'name_en' => $name,
            'name_ckb' => $name,
            'enabled' => true,
        ]);
    }

    private function vehicle(array $attributes = []): Vehicle
    {
        return Vehicle::create(array_merge([
            'stock_no' => uniqid('V-'),
            'vin'      => strtoupper(uniqid('VIN')),
            'make'     => 'Toyota',
            'model'    => 'Camry',
            'status'   => 'purchased',
            'vehicle_location_id' => VehicleLocation::where('is_delivery_default', true)->value('id'),
        ], $attributes));
    }

    /** Headers for Inertia partial reload — sends the actual manifest version to pass the stale-version check. */
    private function partialHeaders(): array
    {
        $manifest = public_path('build/manifest.json');
        $version  = file_exists($manifest) ? hash_file('xxh128', $manifest) : '';

        return [
            'X-Inertia'                   => 'true',
            'X-Inertia-Version'           => $version,
            'X-Inertia-Partial-Data'      => 'deliveries',
            'X-Inertia-Partial-Component' => 'Purchases/Index',
        ];
    }

    public function test_deliveries_prop_is_null_without_partial_header(): void
    {
        $this->actingAs($this->user());
        $this->vehicle();

        $response = $this->get('/purchases');

        $response->assertOk();
        $this->assertNull($response->original->getData()['page']['props']['deliveries']);
    }

    private function delivered(): VehicleLocation
    {
        return VehicleLocation::where('is_delivery_default', true)->firstOrFail();
    }

    public function test_deliveries_returns_only_vehicles_in_the_delivered_stage(): void
    {
        $this->actingAs($this->user());
        $port = $this->location('الميناء')->id;

        $expected = [
            $this->vehicle()->id,
            $this->vehicle(['delivery_approved_at' => now()])->id,
        ];
        $this->vehicle(['vehicle_location_id' => $port]);
        $this->vehicle(['vehicle_location_id' => $port, 'delivery_approved_at' => now()]);
        $this->vehicle(['vehicle_location_id' => null]);
        $this->vehicle(['status' => 'sold']);

        $data = $this->get('/purchases', $this->partialHeaders())
            ->assertOk()
            ->json('props.deliveries');

        $this->assertEqualsCanonicalizing($expected, array_column($data, 'id'));
    }

    public function test_deliveries_filters_by_location(): void
    {
        $this->actingAs($this->user());
        $port      = $this->delivered();
        $warehouse = $this->location('المستودع');

        $this->vehicle(['vehicle_location_id' => $port->id]);
        $this->vehicle(['vehicle_location_id' => $warehouse->id]);

        $data = $this->get('/purchases?location=' . $port->id, $this->partialHeaders())
            ->assertOk()
            ->json('props.deliveries');

        $this->assertCount(1, $data);
        $this->assertEquals($port->id, $data[0]['vehicle_location_id']);
    }

    public function test_deliveries_shows_approved_when_filter_is_approved(): void
    {
        $this->actingAs($this->user());
        $this->vehicle(['delivery_approved_at' => now()]);
        $this->vehicle(['delivery_approved_at' => null]);

        $data = $this->get('/purchases?approval=approved', $this->partialHeaders())
            ->assertOk()
            ->json('props.deliveries');

        $this->assertCount(1, $data);
        $this->assertNotNull($data[0]['delivery_approved_at']);
    }

    public function test_deliveries_filters_by_consignee(): void
    {
        $this->actingAs($this->user());
        $company = Trader::create(['name' => 'شركة أ', 'type' => 'company']);

        $this->vehicle(['consignee_trader_id' => $company->id]);
        $this->vehicle(['consignee_trader_id' => null]);

        $data = $this->get('/purchases?consignee=' . $company->id, $this->partialHeaders())
            ->assertOk()
            ->json('props.deliveries');

        $this->assertCount(1, $data);
        $this->assertEquals($company->id, $data[0]['consignee_trader_id']);
    }

    public function test_approve_delivery_moves_vehicle_to_default_location(): void
    {
        $this->actingAs($this->user());

        // Use the "Delivered" location seeded by migrations as the delivery default
        $defaultLocation = VehicleLocation::where('is_delivery_default', true)->firstOrFail();
        $otherLocation   = $this->location('الميناء');
        $vehicle         = $this->vehicle(['vehicle_location_id' => $otherLocation->id]);

        $this->put("/vehicles/{$vehicle->id}/delivery-approval", [
            'delivery_approved_at'   => now()->toDateString(),
            'delivery_approval_note' => '',
        ])->assertRedirect();

        $this->assertEquals(
            $defaultLocation->id,
            $vehicle->fresh()->vehicle_location_id,
            'Vehicle should auto-move to migration-seeded default delivery location on approval'
        );
        $this->assertDatabaseHas('vehicle_location_histories', [
            'vehicle_id'     => $vehicle->id,
            'to_location_id' => $defaultLocation->id,
        ]);
    }
}