<?php

namespace Tests\Feature;

use App\Models\Garage;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GarageTest extends TestCase
{
    use RefreshDatabase;

    private VehicleLocation $erbil;

    private VehicleLocation $port;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->port = VehicleLocation::create(['name_ar' => 'في الميناء', 'name_en' => 'Port', 'name_ckb' => 'Port', 'enabled' => true, 'sort_order' => 10]);
        $this->erbil = VehicleLocation::create(['name_ar' => 'اربيل', 'name_en' => 'Erbil', 'name_ckb' => 'Erbil', 'enabled' => true, 'sort_order' => 70, 'has_garage' => true]);
    }

    private function car(string $vin, VehicleLocation $location, ?Garage $garage = null): Vehicle
    {
        return Vehicle::create(['stock_no' => substr($vin, -6), 'vin' => $vin, 'make' => 'Toyota', 'model' => 'Camry', 'status' => 'purchased', 'vehicle_location_id' => $location->id, 'garage_id' => $garage?->id]);
    }

    public function test_garages_are_named_from_settings(): void
    {
        $this->post('/settings/garages', ['name' => 'كراج النور'])->assertSessionHasNoErrors();
        $garage = Garage::firstOrFail();

        $this->put("/settings/garages/{$garage->id}", ['name' => 'كراج النور الكبير', 'enabled' => '1'])->assertSessionHasNoErrors();

        $this->assertSame('كراج النور الكبير', $garage->fresh()->name);
    }

    public function test_cars_in_erbil_can_be_put_in_a_garage(): void
    {
        $garage = Garage::create(['name' => 'A']);
        $car = $this->car('4T1BF1FK5GU111111', $this->erbil);

        $this->put('/garages/assign', ['vehicle_ids' => [$car->id], 'garage_id' => $garage->id])->assertSessionHasNoErrors();

        $this->assertSame($garage->id, (int) $car->fresh()->garage_id);
    }

    public function test_a_car_that_is_not_in_erbil_cannot_be_put_in_a_garage(): void
    {
        $garage = Garage::create(['name' => 'A']);
        $car = $this->car('4T1BF1FK5GU111111', $this->port);

        $this->put('/garages/assign', ['vehicle_ids' => [$car->id], 'garage_id' => $garage->id])->assertSessionHasErrors('vehicle_ids');

        $this->assertNull($car->fresh()->garage_id);
    }

    public function test_the_garages_page_counts_the_cars_in_each_garage(): void
    {
        $first = Garage::create(['name' => 'A', 'sort_order' => 1]);
        $second = Garage::create(['name' => 'B', 'sort_order' => 2]);
        $this->car('4T1BF1FK5GU111111', $this->erbil, $first);
        $this->car('4T1BF1FK5GU222222', $this->erbil, $first);
        $this->car('4T1BF1FK5GU333333', $this->erbil);
        // Left Erbil: no longer counted, even though it remembers its garage.
        $this->car('4T1BF1FK5GU444444', $this->port, $second);

        $this->get('/garages')->assertInertia(fn ($page) => $page
            ->component('Garages/Index')
            ->where('garages.0.count', 2)
            ->where('garages.1.count', 0)
            ->where('unassigned', 1)
            ->where('total', 3)
            ->has('vehicles', 3));

        $this->get("/garages?garage={$first->id}")->assertInertia(fn ($page) => $page->has('vehicles', 2));
        $this->get('/garages?garage=none')->assertInertia(fn ($page) => $page->has('vehicles', 1)->where('vehicles.0.vin', '4T1BF1FK5GU333333'));
    }

    public function test_a_location_can_be_marked_as_having_garages(): void
    {
        $this->put("/settings/vehicle-locations/{$this->port->id}", ['name_ar' => 'في الميناء', 'name_en' => 'Port', 'name_ckb' => 'Port', 'color' => '#000000', 'sort_order' => 10, 'enabled' => '1', 'has_garage' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->port->fresh()->has_garage);
    }
}
