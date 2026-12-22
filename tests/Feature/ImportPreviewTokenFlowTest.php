<?php

namespace Tests\Feature;

use App\Models\Trader;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The browser previews a sheet, then confirms it with only the preview token. */
class ImportPreviewTokenFlowTest extends TestCase
{
    use RefreshDatabase;

    private const VIN = 'WBA53FJ08VCX78967';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
    }

    private function preview(string $traderName): array
    {
        $csv = ",,,,,\nBMW 530I,".self::VIN.",2027,10275600,TRKU4454640,{$traderName}\n";

        return $this->withHeader('Accept', 'application/json')
            ->post('/vehicles/import/preview', ['file' => UploadedFile::fake()->createWithContent('Google Sheet - Discharge.csv', $csv)])
            ->assertOk()
            ->json('preview');
    }

    private function confirm(string $token)
    {
        return $this->withHeader('Accept', 'application/json')->post('/vehicles/import', ['preview_token' => $token]);
    }

    public function test_every_confirmation_in_the_same_session_finds_its_preview_file(): void
    {
        // The session remembers the previous confirmation, as it does for a user who imported before.
        $this->withSession(['spreadsheet-import' => ['last-confirmed' => ['type' => 'vehicles', 'name' => 'earlier.csv', 'headers' => [], 'rows' => []]]]);

        foreach (['OLD CO', 'NEW CO', 'NEWEST CO'] as $name) {
            $this->confirm($this->preview($name)['token'])->assertOk();
            $this->assertSame($name, Vehicle::where('vin', self::VIN)->firstOrFail()->trader->name);
        }
    }

    public function test_preview_announces_a_trader_change_for_an_existing_vehicle(): void
    {
        $this->confirm($this->preview('OLD CO')['token'])->assertOk();

        $same = $this->preview('OLD CO');
        $this->assertSame([], $same['changedOwners']);
        $this->assertArrayHasKey(self::VIN, $same['assigned']);

        $changed = $this->preview('NEW CO');
        $this->assertSame([self::VIN => 'OLD CO'], $changed['changedOwners']);
        $this->assertArrayNotHasKey(self::VIN, $changed['assigned']);
    }

    public function test_a_missing_preview_file_gives_a_clear_message_instead_of_an_error(): void
    {
        $token = $this->preview('OLD CO')['token'];
        $traders = Trader::count();
        Storage::disk('local')->deleteDirectory('import-previews');

        $this->confirm($token)->assertStatus(422);
        $this->assertNull(Vehicle::where('vin', self::VIN)->first());
        $this->assertSame($traders, Trader::count());
    }
}
