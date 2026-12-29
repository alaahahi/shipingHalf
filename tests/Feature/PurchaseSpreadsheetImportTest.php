<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Container;
use App\Models\Trader;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PurchaseSpreadsheetImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_headerless_purchase_workbook_is_imported(): void
    {
        $response = $this->post('/vehicles/import', [
            'file' => UploadedFile::fake()->createWithContent(
                'purchases.csv',
                ",,,,,\nMAZDA CX-50 MERIDIAN EDITION (SUV),7MMVABXL8TN458410,2026.0,1.0275589E7,TRKU4454640,salam jalal ayoub company\n",
            ),
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('vehicles', ['vin' => '7MMVABXL8TN458410', 'stock_no' => '10275589']);
        $this->assertDatabaseHas('traders', ['name' => 'salam jalal ayoub company']);
        $this->assertDatabaseHas('containers', ['container_no' => 'TRKU4454640']);

        $vehicle = Vehicle::query()->where('vin', '7MMVABXL8TN458410')->firstOrFail();
        $this->assertSame(Trader::query()->where('name', 'salam jalal ayoub company')->value('id'), $vehicle->trader_id);
        $this->assertSame(Container::query()->where('container_no', 'TRKU4454640')->value('id'), $vehicle->container_id);
    }
}
