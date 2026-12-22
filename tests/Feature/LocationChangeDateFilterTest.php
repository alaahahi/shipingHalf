<?php

namespace Tests\Feature;

use App\Models\Trader;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** Purchases and vehicles can be narrowed to the cars whose location was changed on a given day or period. */
class LocationChangeDateFilterTest extends TestCase
{
    use RefreshDatabase;

    private VehicleLocation $road;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $port = VehicleLocation::create(['name_ar' => 'الميناء', 'name_en' => 'Port', 'name_ckb' => 'Port', 'enabled' => true, 'sort_order' => 1]);
        $this->road = VehicleLocation::create(['name_ar' => 'في الطريق', 'name_en' => 'Road', 'name_ckb' => 'Road', 'enabled' => true, 'sort_order' => 2]);
        $trader = Trader::create(['name' => 'SALAM JALAL']);

        $this->car('YESTERDAY', 'JTDKN3DU5A0111111', $trader, $port, ['2026-12-21 14:30:00']);
        $this->car('TODAYEARLY', 'WBA53FJ08VCX78967', $trader, $port, ['2026-12-22 00:05:00']);
        $this->car('TODAYLATE', '1N4AL3AP8FC222222', $trader, $port, ['2026-12-22 23:55:00']);
        $this->car('TWICE', '2T1BURHE0FC333333', $trader, $port, ['2026-12-10 09:00:00', '2026-12-22 10:00:00']);
        $this->car('NEVER', '3N1AB8CV5SY216748', $trader, $port, []);
        $this->car('LASTWEEK', 'KNAG64J75S5353272', $trader, $port, ['2026-12-15 12:00:00']);
    }

    private function car(string $stock, string $vin, Trader $trader, VehicleLocation $location, array $changes): void
    {
        $vehicle = Vehicle::create(['stock_no' => $stock, 'vin' => $vin, 'make' => 'TOYOTA', 'model' => 'X', 'status' => 'purchased', 'trader_id' => $trader->id, 'vehicle_location_id' => $location->id]);
        foreach ($changes as $when) {
            $vehicle->locationHistory()->create(['from_location_id' => $location->id, 'to_location_id' => $this->road->id, 'changed_at' => $when]);
        }
    }

    private function inertia(string $uri, string $only, string $component)
    {
        $manifest = public_path('build/manifest.json');

        return $this->get($uri, [
            'X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($manifest) ? hash_file('xxh128', $manifest) : '',
            'X-Inertia-Partial-Data' => $only, 'X-Inertia-Partial-Component' => $component,
        ])->assertOk();
    }

    private function purchaseStocks(array $filters): array
    {
        return collect($this->inertia('/purchases?'.http_build_query($filters), 'purchases', 'Purchases/Index')->json('props.purchases.data'))->pluck('stock_no')->sort()->values()->all();
    }

    public function test_one_day_returns_every_car_changed_during_that_whole_day(): void
    {
        $this->assertSame(['TODAYEARLY', 'TODAYLATE', 'TWICE'], $this->purchaseStocks(['moved_from' => '2026-12-22', 'moved_to' => '2026-12-22']));
    }

    public function test_a_period_and_open_ended_ranges_work(): void
    {
        $this->assertSame(['LASTWEEK', 'TWICE', 'YESTERDAY'], $this->purchaseStocks(['moved_from' => '2026-12-10', 'moved_to' => '2026-12-21']));
        $this->assertSame(['TODAYEARLY', 'TODAYLATE', 'TWICE'], $this->purchaseStocks(['moved_from' => '2026-12-22']));
        $this->assertSame(['LASTWEEK', 'TWICE'], $this->purchaseStocks(['moved_to' => '2026-12-15']));
    }

    public function test_without_dates_every_car_is_listed_and_a_bad_date_is_rejected(): void
    {
        $this->assertCount(6, $this->purchaseStocks([]));
        $this->get('/purchases?moved_from=not-a-date', ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_the_filter_combines_with_the_location_filter(): void
    {
        $other = VehicleLocation::create(['name_ar' => 'ثاني', 'name_en' => 'Other', 'name_ckb' => 'Other', 'enabled' => true, 'sort_order' => 3]);
        Vehicle::where('stock_no', 'TODAYLATE')->update(['vehicle_location_id' => $other->id]);

        $this->assertSame(['TODAYLATE'], $this->purchaseStocks(['moved_from' => '2026-12-22', 'moved_to' => '2026-12-22', 'location' => $other->id]));
    }

    public function test_the_vehicles_page_filters_the_same_way(): void
    {
        $rows = $this->inertia('/vehicles?moved_from=2026-12-21&moved_to=2026-12-21', 'vehicles', 'Vehicles/Index')->json('props.vehicles.data');

        $this->assertSame(['YESTERDAY'], collect($rows)->pluck('stock_no')->all());
    }

    public function test_the_excel_export_follows_the_same_dates(): void
    {
        $response = $this->get('/purchases/export?moved_from=2026-12-22&moved_to=2026-12-22')->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'check').'.xlsx';
        copy($response->baseResponse->getFile()->getPathname(), $path);
        $reader = new Reader;
        $reader->open($path);
        $stocks = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $index => $row) if ($index > 1) $stocks[] = $row->toArray()[0];
        }
        $reader->close();
        unlink($path);
        sort($stocks);

        $this->assertSame(['TODAYEARLY', 'TODAYLATE', 'TWICE'], $stocks);
    }
}
