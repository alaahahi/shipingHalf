<?php

namespace Tests\Feature;

use App\Models\Garage;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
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

        // The chosen garage is filtered in the browser, so the page still carries every car.
        $this->get("/garages?garage={$first->id}")->assertInertia(fn ($page) => $page->where('selected', (string) $first->id)->has('vehicles', 3));
    }

    public function test_a_location_can_be_marked_as_having_garages(): void
    {
        $this->put("/settings/vehicle-locations/{$this->port->id}", ['name_ar' => 'في الميناء', 'name_en' => 'Port', 'name_ckb' => 'Port', 'color' => '#000000', 'sort_order' => 10, 'enabled' => '1', 'has_garage' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->port->fresh()->has_garage);
    }

    /** @return list<list<mixed>> the rows of the downloaded sheet */
    private function exported(string $query = ''): array
    {
        $response = $this->get('/garages/export?'.$query)->assertOk();
        $reader = new Reader;
        $reader->open($response->baseResponse->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        return $rows;
    }

    public function test_the_excel_export_follows_the_chosen_garage_and_search(): void
    {
        $garage = Garage::create(['name' => 'A']);
        $this->car('4T1BF1FK5GU111111', $this->erbil, $garage);
        $this->car('4T1BF1FK5GU222222', $this->erbil);
        $this->car('4T1BF1FK5GU444444', $this->port, $garage);

        $all = $this->exported();
        $this->assertSame('VIN', $all[0][1]);
        $this->assertEqualsCanonicalizing(['4T1BF1FK5GU111111', '4T1BF1FK5GU222222'], array_column(array_slice($all, 1), 1));

        $one = $this->exported("garage={$garage->id}");
        $this->assertSame(['4T1BF1FK5GU111111'], array_column(array_slice($one, 1), 1));
        $this->assertContains('A', $one[1]);

        $this->assertSame(['4T1BF1FK5GU222222'], array_column(array_slice($this->exported('search=222222'), 1), 1));
    }

    public function test_the_dashboard_shows_how_many_cars_each_garage_holds(): void
    {
        $first = Garage::create(['name' => 'A', 'sort_order' => 1]);
        Garage::create(['name' => 'B', 'sort_order' => 2]);
        $this->car('4T1BF1FK5GU111111', $this->erbil, $first);
        $this->car('4T1BF1FK5GU222222', $this->erbil);

        $this->get('/')->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->where('garageStats.garages.0.name', 'A')
            ->where('garageStats.garages.0.count', 1)
            ->where('garageStats.garages.1.count', 0)
            ->where('garageStats.unassigned', 1)
            ->where('garageStats.total', 2));
    }

    public function test_a_garage_note_in_french_can_be_written_on_a_car_and_exported(): void
    {
        $car = $this->car('4T1BF1FK5GU111111', $this->erbil);
        $car->update(['notes' => 'ملاحظة قديمة']);
        $note = "Pare-brise cassé à l'arrivée.\nClé de secours reçue.";

        $this->put("/garages/{$car->id}/note", ['garage_note' => $note])->assertSessionHasNoErrors();

        $this->assertSame($note, $car->fresh()->garage_note);
        $this->assertSame('ملاحظة قديمة', $car->fresh()->notes);
        $this->assertContains($note, $this->exported('search=pare-brise')[1]);
        $this->get('/garages')->assertInertia(fn ($page) => $page->where('vehicles.0.garage_note', $note));
    }

    public function test_a_car_that_is_not_in_erbil_takes_no_garage_note(): void
    {
        $car = $this->car('4T1BF1FK5GU111111', $this->port);

        $this->put("/garages/{$car->id}/note", ['garage_note' => 'x'])->assertNotFound();

        $this->assertNull($car->fresh()->garage_note);
    }
}
