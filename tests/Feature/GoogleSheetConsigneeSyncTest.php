<?php

namespace Tests\Feature;

use App\Models\Trader;
use App\Models\TraderAlias;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The consignee ("الشركة المستلمة") must follow the sheet the same way the exporting trader does. */
class GoogleSheetConsigneeSyncTest extends TestCase
{
    use RefreshDatabase;

    private const VIN = 'WBA53FJ08VCX78967';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
    }

    private function csv(string $consignee): string
    {
        return "الشركة المصدرة,وصف السيارة,رقم VIN,رقم BL,رقم الحاوية,الإفراج,المعبر,الشركة المستلمة\n"
            .'SALAM JALAL,2027 BMW 530 XI,'.self::VIN.",10277215,TRKU4467159,لا,ابراهيم خليل,\"{$consignee}\"\n";
    }

    private function sync(string $consignee): array
    {
        return $this->withHeader('Accept', 'application/json')
            ->post('/vehicles/import', ['file' => UploadedFile::fake()->createWithContent('Google Sheet - Discharge.csv', $this->csv($consignee))])
            ->assertOk()
            ->json();
    }

    private function vehicle(): Vehicle
    {
        return Vehicle::query()->with('consigneeTrader')->where('vin', self::VIN)->firstOrFail();
    }

    public function test_consignee_renamed_in_the_sheet_is_updated_on_the_vehicle(): void
    {
        $this->sync('SALAM JALAL');
        $this->assertSame('SALAM JALAL', $this->vehicle()->consigneeTrader->name);

        $report = $this->sync('شريكه ERO')['report'];

        $vehicle = $this->vehicle();
        $this->assertSame('شريكه ERO', $vehicle->consigneeTrader->name);
        $this->assertSame('شريكه ERO', $vehicle->consignee_name);
        $labels = array_column(collect($report['changes'])->firstWhere('vin', self::VIN)['changes'], 'label');
        $this->assertContains('حساب الشركة المستلمة', $labels);
    }

    public function test_unchanged_sheet_consignee_keeps_a_manual_choice(): void
    {
        $this->sync('SALAM JALAL');
        $manual = Trader::create(['name' => 'MANUAL CO', 'type' => 'company']);
        $this->put('/vehicles/'.$this->vehicle()->id.'/consignee-trader', ['consignee_trader_id' => $manual->id]);
        $this->assertSame('MANUAL CO', $this->vehicle()->consigneeTrader?->name, 'the manual consignee route must exist');

        $this->sync('SALAM JALAL');
        $this->assertSame('MANUAL CO', $this->vehicle()->consigneeTrader->name);

        $this->sync('شريكه ERO');
        $this->assertSame('شريكه ERO', $this->vehicle()->consigneeTrader->name);
    }

    public function test_vehicle_imported_before_the_consignee_was_tracked_follows_the_sheet(): void
    {
        $old = Trader::create(['name' => 'SALAM JALAL', 'type' => 'company']);
        Vehicle::create(['stock_no' => '10275600', 'vin' => self::VIN, 'make' => 'BMW', 'model' => '530', 'status' => 'purchased',
            'trader_id' => Trader::create(['name' => 'SALAM JALAL TRADER'])->id, 'consignee_trader_id' => $old->id, 'consignee_name' => $old->name]);

        $this->sync('شريكه ERO');

        $this->assertSame('شريكه ERO', $this->vehicle()->consigneeTrader->name);
    }

    public function test_sheet_consignee_that_is_an_alias_of_the_current_one_changes_nothing(): void
    {
        $current = Trader::create(['name' => 'Current Co', 'type' => 'company']);
        TraderAlias::remember($current, 'Sheet Name');
        Vehicle::create(['stock_no' => '10275600', 'vin' => self::VIN, 'make' => 'BMW', 'model' => '530', 'status' => 'purchased',
            'trader_id' => Trader::create(['name' => 'SALAM JALAL'])->id, 'consignee_trader_id' => $current->id, 'consignee_name' => $current->name]);

        $this->sync('Sheet Name');

        $this->assertSame($current->id, $this->vehicle()->consignee_trader_id);
    }

    public function test_blank_sheet_consignee_keeps_the_current_one(): void
    {
        $this->sync('SALAM JALAL');
        $this->sync('');

        $this->assertSame('SALAM JALAL', $this->vehicle()->consigneeTrader->name);
    }

    public function test_preview_announces_a_consignee_change(): void
    {
        $this->sync('SALAM JALAL');

        $preview = fn (string $name) => $this->withHeader('Accept', 'application/json')
            ->post('/vehicles/import/preview', ['file' => UploadedFile::fake()->createWithContent('Google Sheet - Discharge.csv', $this->csv($name))])
            ->assertOk()->json('preview');

        $this->assertSame([], $preview('SALAM JALAL')['changedConsignees']);
        $this->assertSame([self::VIN => ['old' => 'SALAM JALAL', 'new' => 'شريكه ERO']], $preview('شريكه ERO')['changedConsignees']);
    }
}
