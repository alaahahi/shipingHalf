<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Trader;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Cars listed in a file move to "في الطريق <معبر>" according to the crossing stored on each car. */
class VehicleBulkLocationTest extends TestCase
{
    use RefreshDatabase;

    private VehicleLocation $port;
    private VehicleLocation $roadIbrahim;
    private VehicleLocation $roadBazarkan;
    private VehicleLocation $atIbrahim;
    private Trader $amin;
    private Trader $noPhone;

    private const VINS = [
        'ibrahim' => 'JTDKN3DU5A0111111', 'bazarkan' => 'WBA53FJ08VCX78967', 'hajji' => '1N4AL3AP8FC222222',
        'further' => '2T1BURHE0FC333333', 'already' => '3N1AB8CV5SY216748', 'nocrossing' => 'KNAG64J75S5353272', 'other' => '5XYP34GC1SG601735', 'roadhajji' => '4T1BF1FK5GU444444',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->port = VehicleLocation::create(['name_ar' => 'في الميناء', 'name_en' => 'Port', 'name_ckb' => 'Port', 'enabled' => true, 'sort_order' => 10]);
        $this->roadIbrahim = VehicleLocation::create(['name_ar' => 'في الطريق ابراهيم خليل', 'name_en' => 'On road', 'name_ckb' => 'x', 'enabled' => true, 'sort_order' => 50]);
        $this->roadBazarkan = VehicleLocation::create(['name_ar' => 'في الطريق بازركان', 'name_en' => 'On road 2', 'name_ckb' => 'x', 'enabled' => true, 'sort_order' => 51]);
        $this->atIbrahim = VehicleLocation::create(['name_ar' => 'ابراهيم خليل', 'name_en' => 'At border', 'name_ckb' => 'x', 'enabled' => true, 'sort_order' => 60]);
        $this->amin = Trader::create(['name' => 'مؤسسة الأمين', 'phone' => '+9647508991717']);
        $this->noPhone = Trader::create(['name' => 'بدون هاتف']);

        $this->car('ibrahim', 'إبراهيم الخليل', $this->port, $this->amin);
        $this->car('bazarkan', 'بازركان', $this->port, $this->amin);
        $this->car('hajji', 'حاج عمران', $this->port, $this->amin);
        $this->car('further', 'ابراهيم خليل', $this->atIbrahim, $this->noPhone);
        $this->car('already', 'ابراهيم خليل', $this->roadIbrahim, $this->noPhone);
        $this->car('nocrossing', null, $this->port, $this->noPhone);
        $this->car('other', 'بازركان', $this->port, $this->noPhone);
    }

    private function car(string $key, ?string $crossing, VehicleLocation $location, Trader $trader): Vehicle
    {
        return Vehicle::create([
            'stock_no' => 'S-'.$key, 'vin' => self::VINS[$key], 'make' => 'TOYOTA', 'model' => strtoupper($key), 'status' => 'purchased',
            'trader_id' => $trader->id, 'vehicle_location_id' => $location->id, 'crossing_point' => $crossing,
        ]);
    }

    private function vehicle(string $key): Vehicle
    {
        return Vehicle::where('vin', self::VINS[$key])->firstOrFail()->load('location');
    }

    private function text(array $keys): string
    {
        return collect($keys)->map(fn ($key) => 'TOYOTA '.self::VINS[$key].' 2025 10279168 TRKU4460703')->implode("\n");
    }

    private function send(string $uri, array $payload)
    {
        return $this->withHeader('Accept', 'application/json')->post($uri, $payload);
    }

    public function test_preview_sorts_listed_cars_by_what_will_happen_to_them(): void
    {
        $text = $this->text(['ibrahim', 'bazarkan', 'hajji', 'further', 'already', 'nocrossing'])."\nZZZ ".strtolower('1HGCM82633A004352');

        $data = $this->send('/vehicles/bulk-location/preview', ['text' => $text])->assertOk()->json();

        $moves = collect($data['will_move'])->keyBy('vin');
        $this->assertEqualsCanonicalizing([self::VINS['ibrahim'], self::VINS['bazarkan']], $moves->keys()->all());
        $this->assertSame('في الطريق ابراهيم خليل', $moves[self::VINS['ibrahim']]['to']);
        $this->assertSame('في الميناء', $moves[self::VINS['ibrahim']]['from']);
        $this->assertSame('في الطريق بازركان', $moves[self::VINS['bazarkan']]['to']);
        $this->assertSame([self::VINS['already']], array_column($data['already'], 'vin'));
        $reasons = collect($data['skipped'])->keyBy('vin');
        $this->assertEqualsCanonicalizing([self::VINS['hajji'], self::VINS['further'], self::VINS['nocrossing']], $reasons->keys()->all());
        $this->assertStringContainsString('لا يوجد موقع', $reasons[self::VINS['hajji']]['reason']);
        $this->assertStringContainsString('أبعد', $reasons[self::VINS['further']]['reason']);
        $this->assertStringContainsString('معبر', $reasons[self::VINS['nocrossing']]['reason']);
        $this->assertSame(['1HGCM82633A004352'], $data['missing']);
        $this->assertSame(0, Vehicle::where('vehicle_location_id', $this->roadIbrahim->id)->count() - 1, 'preview must not move anything');
    }

    public function test_preview_reads_vins_from_a_csv_file(): void
    {
        $csv = "model,vin\nCamry,".self::VINS['ibrahim']."\n";

        $data = $this->send('/vehicles/bulk-location/preview', ['file' => UploadedFile::fake()->createWithContent('cars.csv', $csv)])->assertOk()->json();

        $this->assertSame([self::VINS['ibrahim']], array_column($data['will_move'], 'vin'));
    }

    public function test_preview_without_any_vin_is_rejected(): void
    {
        $this->send('/vehicles/bulk-location/preview', ['text' => 'no vins here 123'])->assertStatus(422);
    }

    public function test_apply_moves_only_eligible_cars_and_records_history(): void
    {
        $ids = Vehicle::whereIn('vin', array_values(self::VINS))->pluck('id')->all();

        $data = $this->send('/vehicles/bulk-location', ['vehicle_ids' => $ids])->assertOk()->json();

        $this->assertSame(3, $data['moved']);
        $this->assertSame('في الطريق ابراهيم خليل', $this->vehicle('ibrahim')->location->name_ar);
        $this->assertSame('في الطريق بازركان', $this->vehicle('bazarkan')->location->name_ar);
        $this->assertSame('في الطريق بازركان', $this->vehicle('other')->location->name_ar);
        $this->assertSame('في الميناء', $this->vehicle('hajji')->location->name_ar);
        $this->assertSame('ابراهيم خليل', $this->vehicle('further')->location->name_ar);
        $history = $this->vehicle('ibrahim')->locationHistory()->first();
        $this->assertSame($this->port->id, $history->from_location_id);
        $this->assertSame($this->roadIbrahim->id, $history->to_location_id);

        $groups = collect($data['traders'])->keyBy('trader_id');
        $this->assertCount(2, $groups);
        $this->assertSame(2, count($groups[$this->amin->id]['vehicles']));
        $this->assertTrue($groups[$this->amin->id]['has_phone']);
        $this->assertFalse($groups[$this->noPhone->id]['has_phone']);
    }

    public function test_one_whatsapp_message_per_trader_lists_all_their_cars(): void
    {
        AppSetting::create(['key' => 'wa_queue_enabled', 'value' => '1']);
        AppSetting::create(['key' => 'wa_queue_base_url', 'value' => 'https://wa.test']);
        AppSetting::create(['key' => 'wa_queue_sender_id', 'value' => '1']);
        Http::fake(['wa.test/*' => Http::response(['data' => ['id' => 'q1']], 200)]);
        $ids = Vehicle::whereIn('vin', [self::VINS['ibrahim'], self::VINS['bazarkan']])->pluck('id')->all();
        $this->send('/vehicles/bulk-location', ['vehicle_ids' => $ids])->assertOk();

        $this->send('/vehicles/bulk-location/notify', ['trader_id' => $this->amin->id, 'vehicle_ids' => $ids])->assertOk()->assertJson(['ok' => true]);

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $message = $request['message'];

            return $request['phone'] === '+9647508991717'
                && str_contains($message, self::VINS['ibrahim']) && str_contains($message, self::VINS['bazarkan'])
                && str_contains($message, 'في الطريق ابراهيم خليل') && str_contains($message, 'في الطريق بازركان');
        });
        $this->assertSame(1, $this->vehicle('ibrahim')->messageLogs()->count());
        $this->assertSame('sent', $this->vehicle('bazarkan')->messageLogs()->first()->status);
    }

    public function test_notify_refuses_a_trader_without_phone_or_foreign_cars(): void
    {
        $other = Vehicle::where('vin', self::VINS['other'])->value('id');
        $mine = Vehicle::where('vin', self::VINS['ibrahim'])->value('id');

        $this->send('/vehicles/bulk-location/notify', ['trader_id' => $this->noPhone->id, 'vehicle_ids' => [$other]])->assertStatus(422);
        $this->send('/vehicles/bulk-location/notify', ['trader_id' => $this->amin->id, 'vehicle_ids' => [$other]])->assertStatus(422);
        $this->assertNotNull($mine);
    }

    // ---- forced crossing: every listed car goes via the chosen crossing, with a note when its crossing changes ----

    public function test_forced_crossing_preview_moves_every_listed_car_and_notes_the_crossing_changes(): void
    {
        $this->car('roadhajji', 'حاج عمران', $this->roadIbrahim, $this->noPhone);
        $text = $this->text(['ibrahim', 'bazarkan', 'hajji', 'further', 'already', 'nocrossing', 'roadhajji']);

        $data = $this->send('/vehicles/bulk-location/preview', ['text' => $text, 'forced_crossing' => 'ابراهيم خليل'])->assertOk()->json();

        $moves = collect($data['will_move'])->keyBy('vin');
        $this->assertEqualsCanonicalizing([self::VINS['ibrahim'], self::VINS['bazarkan'], self::VINS['hajji'], self::VINS['nocrossing'], self::VINS['roadhajji']], $moves->keys()->all());
        $this->assertSame('في الطريق ابراهيم خليل', $moves[self::VINS['bazarkan']]['to']);
        $this->assertNull($moves[self::VINS['ibrahim']]['note'], 'same crossing: no note');
        $this->assertStringContainsString('من بازركان إلى ابراهيم خليل', $moves[self::VINS['bazarkan']]['note']);
        $this->assertStringContainsString('من حاج عمران إلى ابراهيم خليل', $moves[self::VINS['hajji']]['note']);
        $this->assertStringContainsString('ابراهيم خليل', $moves[self::VINS['nocrossing']]['note']);
        $this->assertFalse($moves[self::VINS['roadhajji']]['location_changes'], 'already on that road: only the crossing and note change');
        $this->assertTrue($moves[self::VINS['hajji']]['location_changes']);
        $this->assertSame([self::VINS['already']], array_column($data['already'], 'vin'));
        $this->assertSame([self::VINS['further']], array_column($data['skipped'], 'vin'));
        $this->assertSame('حاج عمران', $this->vehicle('hajji')->crossing_point, 'preview must not change anything');
    }

    public function test_forced_crossing_apply_updates_the_crossing_and_writes_the_note_only_when_it_changed(): void
    {
        $this->car('roadhajji', 'حاج عمران', $this->roadIbrahim, $this->noPhone);
        $ids = Vehicle::whereIn('vin', array_merge(array_values(self::VINS), [self::VINS['roadhajji']]))->pluck('id')->all();

        $data = $this->send('/vehicles/bulk-location', ['vehicle_ids' => $ids, 'forced_crossing' => 'ابراهيم خليل'])->assertOk()->json();

        $hajji = $this->vehicle('hajji');
        $this->assertSame('ابراهيم خليل', $hajji->crossing_point);
        $this->assertSame('في الطريق ابراهيم خليل', $hajji->location->name_ar);
        $this->assertStringContainsString('من حاج عمران إلى ابراهيم خليل', $hajji->notes);
        $this->assertNull($this->vehicle('ibrahim')->notes);
        $this->assertNull($this->vehicle('already')->notes);
        $roadHajji = $this->vehicle('roadhajji');
        $this->assertSame('ابراهيم خليل', $roadHajji->crossing_point);
        $this->assertNotNull($roadHajji->notes);
        $this->assertSame(0, $roadHajji->locationHistory()->count(), 'location did not change, so no history row');
        $this->assertSame('ابراهيم خليل', $this->vehicle('further')->location->name_ar);
        $this->assertSame('ابراهيم خليل', $this->vehicle('further')->crossing_point);
        $this->assertNull($this->vehicle('further')->notes);

        $listed = collect($data['traders'])->flatMap(fn ($group) => $group['vehicles'])->pluck('vin');
        $this->assertFalse($listed->contains(self::VINS['roadhajji']), 'cars whose location did not change are not part of the WhatsApp message');
        $this->assertTrue($listed->contains(self::VINS['hajji']));
    }

    public function test_a_second_note_is_added_below_the_first(): void
    {
        $car = $this->vehicle('hajji');
        $car->update(['notes' => 'ملاحظة قديمة']);

        $this->send('/vehicles/bulk-location', ['vehicle_ids' => [$car->id], 'forced_crossing' => 'بازركان'])->assertOk();

        $notes = $this->vehicle('hajji')->notes;
        $this->assertStringStartsWith('ملاحظة قديمة', $notes);
        $this->assertStringContainsString('إلى بازركان', $notes);
    }

    public function test_a_forced_crossing_without_a_matching_road_location_is_rejected(): void
    {
        $this->send('/vehicles/bulk-location/preview', ['text' => $this->text(['hajji']), 'forced_crossing' => 'حاج عمران'])->assertStatus(422);
        $this->send('/vehicles/bulk-location', ['vehicle_ids' => [$this->vehicle('hajji')->id], 'forced_crossing' => 'حاج عمران'])->assertStatus(422);
        $this->assertSame('حاج عمران', $this->vehicle('hajji')->crossing_point);
    }}
