<?php

namespace Tests\Feature;

use App\Models\Trader;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseDeliveryTabTest extends TestCase
{
    use RefreshDatabase;

    private function location(string $name, bool $isDeliveryDefault = false): VehicleLocation
    {
        return VehicleLocation::create([
            'name'                => $name,
            'name_en'             => $name,
            'enabled'             => true,
            'is_delivery_default' => $isDeliveryDefault,
        ]);
    }

    private function trader(string $name = 'Test Trader'): Trader
    {
        return Trader::create(['name' => $name, 'type' => 'trader']);
    }

    private function vehicle(array $attributes = []): Vehicle
    {
        return Vehicle::create(array_merge([
            'stock_no' => uniqid('V-'),
            'vin'      => strtoupper(uniqid('VIN')),
            'make'     => 'Toyota',
            'model'    => 'Camry',
            'status'   => 'purchased',
        ], $attributes));
    }

    public function test_deliveries_prop_is_null_without_partial_header(): void
    {
        $this->vehicle();

        $response = $this->get('/purchases');

        $response->assertOk();
        $this->assertNull($response->original->getData()['page']['props']['deliveries']);
    }

    public function test_deliveries_prop_returns_all_purchased_vehicles(): void
    {
        $this->vehicle();
        $this->vehicle();
        $this->vehicle(['status' => 'sold']);

        $response = $this->get('/purchases', [
            'X-Inertia'              => 'true',
            'X-Inertia-Partial-Data' => 'deliveries',
            'X-Inertia-Partial-Component' => 'Purchases/Index',
        ]);

        $response->assertOk();
        $data = $response->json('props.deliveries');
        $this->assertCount(2, $data);
    }

    public function test_deliveries_filters_by_location(): void
    {
        $port      = $this->location('الميناء');
        $warehouse = $this->location('المستودع');

        $this->vehicle(['vehicle_location_id' => $port->id]);
        $this->vehicle(['vehicle_location_id' => $warehouse->id]);

        $response = $this->get('/purchases?location=' . $port->id, [
            'X-Inertia'              => 'true',
            'X-Inertia-Partial-Data' => 'deliveries',
            'X-Inertia-Partial-Component' => 'Purchases/Index',
        ]);

        $data = $response->json('props.deliveries');
        $this->assertCount(1, $data);
        $this->assertEquals($port->id, $data[0]['vehicle_location_id']);
    }

    public function test_deliveries_filters_pending_approval(): void
    {
        $this->vehicle(['delivery_approved_at' => now()]);
        $this->vehicle(['delivery_approved_at' => null]);

        $response = $this->get('/purchases?approval=pending', [
            'X-Inertia'              => 'true',
            'X-Inertia-Partial-Data' => 'deliveries',
            'X-Inertia-Partial-Component' => 'Purchases/Index',
        ]);

        $data = $response->json('props.deliveries');
        $this->assertCount(1, $data);
        $this->assertNull($data[0]['delivery_approved_at']);
    }

    public function test_deliveries_filters_approved(): void
    {
        $this->vehicle(['delivery_approved_at' => now()]);
        $this->vehicle(['delivery_approved_at' => null]);

        $response = $this->get('/purchases?approval=approved', [
            'X-Inertia'              => 'true',
            'X-Inertia-Partial-Data' => 'deliveries',
            'X-Inertia-Partial-Component' => 'Purchases/Index',
        ]);

        $data = $response->json('props.deliveries');
        $this->assertCount(1, $data);
        $this->assertNotNull($data[0]['delivery_approved_at']);
    }

    public function test_deliveries_filters_by_consignee(): void
    {
        $company = Trader::create(['name' => 'شركة أ', 'type' => 'company']);

        $this->vehicle(['consignee_trader_id' => $company->id]);
        $this->vehicle(['consignee_trader_id' => null]);

        $response = $this->get('/purchases?consignee=' . $company->id, [
            'X-Inertia'              => 'true',
            'X-Inertia-Partial-Data' => 'deliveries',
            'X-Inertia-Partial-Component' => 'Purchases/Index',
        ]);

        $data = $response->json('props.deliveries');
        $this->assertCount(1, $data);
        $this->assertEquals($company->id, $data[0]['consignee_trader_id']);
    }

    public function test_deliveries_pending_come_before_approved(): void
    {
        $this->vehicle(['delivery_approved_at' => now()]);
        $this->vehicle(['delivery_approved_at' => null]);

        $response = $this->get('/purchases', [
            'X-Inertia'              => 'true',
            'X-Inertia-Partial-Data' => 'deliveries',
            'X-Inertia-Partial-Component' => 'Purchases/Index',
        ]);

        $data = $response->json('props.deliveries');
        $this->assertNull($data[0]['delivery_approved_at'], 'Pending should be first');
        $this->assertNotNull($data[1]['delivery_approved_at']);
    }

    public function test_approve_delivery_moves_vehicle_to_default_location(): void
    {
        $defaultLocation = $this->location('تم التسليم', isDeliveryDefault: true);
        $otherLocation   = $this->location('الميناء');
        $vehicle         = $this->vehicle(['vehicle_location_id' => $otherLocation->id]);

        $this->patchJson("/vehicles/{$vehicle->id}/delivery-approval", [
            'delivery_approved_at'   => now()->toDateString(),
            'delivery_approval_note' => '',
        ])->assertOk();

        $this->assertEquals($defaultLocation->id, $vehicle->fresh()->vehicle_location_id);
        $this->assertDatabaseHas('vehicle_location_history', [
            'vehicle_id'     => $vehicle->id,
            'to_location_id' => $defaultLocation->id,
        ]);
    }
}