<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Trader;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class PurchaseExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $delivered = VehicleLocation::where('is_delivery_default', true)->value('id');
        $port = VehicleLocation::create(['name_ar' => 'الميناء', 'name_en' => 'Port', 'name_ckb' => 'Port', 'enabled' => true])->id;
        $trader = Trader::create(['name' => 'SALAM JALAL', 'phone' => '+9647508991717']);
        $container = Container::create(['container_no' => 'SKIU9056918']);

        $this->car('S1', 'JTDKN3DU5A0111111', 'TOYOTA', $trader, $delivered, ['container_id' => $container->id, 'delivery_approved_at' => '2026-12-10', 'purchase_price' => 5000]);
        $this->car('S2', 'WBA53FJ08VCX78967', 'BMW', $trader, $delivered);
        $this->car('S3', '1N4AL3AP8FC222222', 'NISSAN', $trader, $port);
        $this->car('S4', '2T1BURHE0FC333333', 'TOYOTA', $trader, $port, ['status' => 'sold']);
    }

    private function car(string $stock, string $vin, string $make, Trader $trader, int $location, array $extra = []): void
    {
        Vehicle::create(array_merge([
            'stock_no' => $stock, 'vin' => $vin, 'make' => $make, 'model' => 'X', 'status' => 'purchased',
            'trader_id' => $trader->id, 'vehicle_location_id' => $location,
        ], $extra));
    }

    /** @return list<list<mixed>> rows of the downloaded workbook, header first */
    private function download(string $query): array
    {
        $response = $this->get('/purchases/export?'.$query)->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));

        $path = tempnam(sys_get_temp_dir(), 'check').'.xlsx';
        copy($response->baseResponse->getFile()->getPathname(), $path);
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) $rows[] = $row->toArray();
        }
        $reader->close();
        unlink($path);

        return $rows;
    }

    private function stocks(array $rows): array
    {
        return collect(array_slice($rows, 1))->pluck(0)->sort()->values()->all();
    }

    public function test_purchases_tab_exports_every_purchased_vehicle_with_a_header_row(): void
    {
        $rows = $this->download('');

        $this->assertSame(['المخزون', 'VIN'], array_slice($rows[0], 0, 2));
        $this->assertSame(['S1', 'S2', 'S3'], $this->stocks($rows));
    }

    public function test_delivered_tab_exports_only_the_delivered_stage(): void
    {
        $this->assertSame(['S1', 'S2'], $this->stocks($this->download('tab=delivery')));
    }

    public function test_search_and_filters_narrow_the_export(): void
    {
        $this->assertSame(['S1'], $this->stocks($this->download('tab=delivery&approval=approved')));
        $this->assertSame(['S2'], $this->stocks($this->download('tab=delivery&search=bmw')));
        $this->assertSame(['S1', 'S4'], $this->stocks($this->download('search=toyota')), 'a search covers every status, like the list on screen');
    }

    public function test_rows_carry_the_vehicle_details(): void
    {
        $row = $this->download('search=skiu9056918')[1];

        $this->assertContains('SKIU9056918', $row);
        $this->assertContains('SALAM JALAL', $row);
        $this->assertContains('+9647508991717', $row);
        $this->assertContains('2026-12-10', $row);
        $this->assertContainsEquals(5000, $row);
    }
}
