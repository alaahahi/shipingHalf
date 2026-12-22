<?php

namespace Tests\Feature;

use App\Models\Trader;
use App\Models\TraderAlias;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class GoogleSheetTraderSyncTest extends TestCase
{
    use RefreshDatabase;

    private const VIN = 'WBA53FJ08VCX78967';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function sync(string $traderName): array
    {
        $csv = ",,,,,\nBMW 530I,".self::VIN.",2027,10275600,TRKU4454640,{$traderName}\n";

        return $this->withHeader('Accept', 'application/json')
            ->post('/vehicles/import', ['file' => UploadedFile::fake()->createWithContent('Google Sheet - Discharge.csv', $csv)])
            ->assertOk()
            ->json();
    }

    private function vehicle(): Vehicle
    {
        return Vehicle::query()->where('vin', self::VIN)->firstOrFail();
    }

    private function legacyVehicle(Trader $trader): Vehicle
    {
        return Vehicle::create(['stock_no' => '10275600', 'vin' => self::VIN, 'make' => 'BMW', 'model' => '530I', 'status' => 'purchased', 'trader_id' => $trader->id]);
    }

    public function test_trader_renamed_in_the_sheet_is_updated_on_the_vehicle(): void
    {
        $this->sync('OLD CO');
        $this->assertSame('OLD CO', $this->vehicle()->trader->name);

        $report = $this->sync('NEW CO')['report'];

        $this->assertSame('NEW CO', $this->vehicle()->trader->name);
        $changes = collect($report['changes'])->firstWhere('vin', self::VIN)['changes'];
        $this->assertSame(['الشركة المصدرة'], array_column($changes, 'label'));
    }

    public function test_manual_owner_change_survives_while_the_sheet_name_is_unchanged(): void
    {
        $this->sync('OLD CO');
        $manual = Trader::create(['name' => 'MANUAL CO']);
        $this->put('/vehicles/'.$this->vehicle()->id.'/trader', ['trader_id' => $manual->id])->assertRedirect();

        $this->sync('OLD CO');
        $this->assertSame('MANUAL CO', $this->vehicle()->trader->name);

        $this->sync('NEWER CO');
        $this->assertSame('NEWER CO', $this->vehicle()->trader->name);
    }

    public function test_vehicle_imported_before_the_sheet_name_was_tracked_follows_the_sheet(): void
    {
        $this->legacyVehicle(Trader::create(['name' => 'SALAM JALAL']));

        $this->sync('SALAM JALAL AYOUB');

        $this->assertSame('SALAM JALAL AYOUB', $this->vehicle()->trader->name);
    }

    public function test_sheet_name_that_is_an_alias_of_the_current_trader_changes_nothing(): void
    {
        $trader = Trader::create(['name' => 'Current Co', 'type' => 'trader']);
        TraderAlias::remember($trader, 'Sheet Name');
        $this->legacyVehicle($trader);

        $report = $this->sync('Sheet Name')['report'];

        $this->assertSame($trader->id, $this->vehicle()->trader_id);
        $changes = collect($report['changes'])->firstWhere('vin', self::VIN)['changes'] ?? [];
        $this->assertNotContains('الشركة المصدرة', array_column($changes, 'label'));
    }
}
