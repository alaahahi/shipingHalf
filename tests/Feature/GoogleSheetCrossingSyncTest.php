<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** A crossing forced from the bulk-location file must survive the next sheet sync, unless the sheet itself changes. */
class GoogleSheetCrossingSyncTest extends TestCase
{
    use RefreshDatabase;

    private const VIN = 'WBA53FJ08VCX78967';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        VehicleLocation::create(['name_ar' => 'في الميناء', 'name_en' => 'Port', 'name_ckb' => 'Port', 'enabled' => true, 'sort_order' => 1]);
        VehicleLocation::create(['name_ar' => 'في الطريق ابراهيم خليل', 'name_en' => 'Road', 'name_ckb' => 'Road', 'enabled' => true, 'sort_order' => 50]);
    }

    private function upload(string $crossing)
    {
        return UploadedFile::fake()->createWithContent('Google Sheet - Discharge.csv',
            "الشركة المصدرة,وصف السيارة,رقم VIN,رقم BL,رقم الحاوية,الإفراج,المعبر,الشركة المستلمة\n"
            ."SALAM JALAL,2027 BMW 530 XI,".self::VIN.",10277215,TRKU4467159,لا,{$crossing},SALAM JALAL\n");
    }

    private function sync(string $crossing): void
    {
        $this->withHeader('Accept', 'application/json')->post('/vehicles/import', ['file' => $this->upload($crossing)])->assertOk();
    }

    private function preview(string $crossing): array
    {
        return $this->withHeader('Accept', 'application/json')->post('/vehicles/import/preview', ['file' => $this->upload($crossing)])->assertOk()->json('preview');
    }

    private function vehicle(): Vehicle
    {
        return Vehicle::where('vin', self::VIN)->firstOrFail();
    }

    private function force(string $crossing): void
    {
        $this->withHeader('Accept', 'application/json')->post('/vehicles/bulk-location', ['vehicle_ids' => [$this->vehicle()->id], 'forced_crossing' => $crossing])->assertOk();
    }

    public function test_the_sheet_crossing_is_remembered_on_import(): void
    {
        $this->sync('حاج عمران');

        $this->assertSame('حاج عمران', $this->vehicle()->crossing_point);
        $this->assertSame('حاج عمران', $this->vehicle()->sheet_crossing_name);
    }

    public function test_a_forced_crossing_survives_a_sync_while_the_sheet_still_says_the_old_one(): void
    {
        $this->sync('حاج عمران');
        $this->force('ابراهيم خليل');

        $this->sync('حاج عمران');

        $this->assertSame('ابراهيم خليل', $this->vehicle()->crossing_point);
        $this->assertStringContainsString('من حاج عمران إلى ابراهيم خليل', $this->vehicle()->notes);
    }

    public function test_the_sheet_wins_again_once_it_names_a_different_crossing(): void
    {
        $this->sync('حاج عمران');
        $this->force('ابراهيم خليل');

        $this->sync('بازركان');

        $this->assertSame('بازركان', $this->vehicle()->crossing_point);
    }

    public function test_a_car_that_was_not_forced_still_follows_the_sheet(): void
    {
        $this->sync('حاج عمران');
        $this->sync('ابراهيم خليل');

        $this->assertSame('ابراهيم خليل', $this->vehicle()->crossing_point);
    }

    public function test_a_car_imported_before_crossings_were_tracked_follows_the_sheet(): void
    {
        $this->sync('حاج عمران');
        $this->vehicle()->update(['sheet_crossing_name' => null, 'crossing_point' => 'قديم']);

        $this->sync('حاج عمران');

        $this->assertSame('حاج عمران', $this->vehicle()->crossing_point);
    }

    public function test_the_preview_lists_the_crossing_differences_before_importing(): void
    {
        $this->sync('حاج عمران');
        $this->force('ابراهيم خليل');

        $this->assertSame([], $this->preview('ابراهيم خليل')['changedCrossings'], 'no difference: nothing to list');
        $this->assertSame(
            [self::VIN => ['system' => 'ابراهيم خليل', 'sheet' => 'حاج عمران', 'kept' => true]],
            $this->preview('حاج عمران')['changedCrossings'],
        );
        $this->assertSame(
            [self::VIN => ['system' => 'ابراهيم خليل', 'sheet' => 'بازركان', 'kept' => false]],
            $this->preview('بازركان')['changedCrossings'],
        );
        $this->assertSame('ابراهيم خليل', $this->vehicle()->crossing_point, 'preview must not change anything');
    }
}
