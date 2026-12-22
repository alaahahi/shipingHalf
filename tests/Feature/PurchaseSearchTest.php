<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Trader;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $amin = Trader::create(['name' => 'مؤسسة الأمين', 'phone' => '+9647508991717']);
        $salam = Trader::create(['name' => 'SALAM JALAL']);
        $nour = Trader::create(['name' => 'شركة النور', 'type' => 'company']);
        $delivered = VehicleLocation::where('is_delivery_default', true)->value('id');
        $port = VehicleLocation::create(['name_ar' => 'الميناء', 'name_en' => 'Port', 'name_ckb' => 'Port', 'enabled' => true])->id;
        $container = Container::create(['container_no' => 'SKIU9056918']);

        $this->car('S1', 'JTDKN3DU5A0111111', 'TOYOTA', 'CAMRY LE', $amin, $port, ['container_id' => $container->id]);
        $this->car('S2', 'WBA53FJ08VCX78967', 'BMW', '530I', $salam, $delivered, ['consignee_trader_id' => $nour->id]);
        $this->car('S3', '1N4AL3AP8FC222222', 'NISSAN', 'SENTRA SR', $salam, $port);
    }

    private function car(string $stock, string $vin, string $make, string $model, Trader $trader, int $location, array $extra = []): Vehicle
    {
        return Vehicle::create(array_merge([
            'stock_no' => $stock, 'vin' => $vin, 'make' => $make, 'model' => $model, 'status' => 'purchased',
            'trader_id' => $trader->id, 'vehicle_location_id' => $location,
        ], $extra));
    }

    private function headers(string $only): array
    {
        $manifest = public_path('build/manifest.json');

        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => file_exists($manifest) ? hash_file('xxh128', $manifest) : '',
            'X-Inertia-Partial-Data' => $only,
            'X-Inertia-Partial-Component' => 'Purchases/Index',
        ];
    }

    private function purchases(string $search): array
    {
        $rows = $this->get('/purchases?'.http_build_query(['search' => $search]), $this->headers('purchases'))->assertOk()->json('props.purchases.data');

        return collect($rows)->pluck('stock_no')->sort()->values()->all();
    }

    private function deliveries(string $search): array
    {
        $rows = $this->get('/purchases?'.http_build_query(['search' => $search]), $this->headers('deliveries'))->assertOk()->json('props.deliveries');

        return collect($rows)->pluck('stock_no')->sort()->values()->all();
    }

    public function test_blank_search_returns_everything(): void
    {
        $this->assertSame(['S1', 'S2', 'S3'], $this->purchases(''));
    }

    public function test_words_may_come_from_different_columns_in_any_order(): void
    {
        $this->assertSame(['S1'], $this->purchases('toyota camry'));
        $this->assertSame(['S1'], $this->purchases('camry toyota'));
        $this->assertSame(['S2'], $this->purchases('bmw salam'));
    }

    public function test_every_word_must_match(): void
    {
        $this->assertSame([], $this->purchases('toyota bmw'));
    }

    public function test_arabic_spelling_variants_match(): void
    {
        $this->assertSame(['S1'], $this->purchases('موسسه الامين'));
    }

    public function test_the_tail_of_a_vin_matches(): void
    {
        $this->assertSame(['S2'], $this->purchases('78967'));
    }

    public function test_phone_numbers_match_in_any_common_format(): void
    {
        $this->assertSame(['S1'], $this->purchases('0750 899 1717'));
        $this->assertSame(['S1'], $this->purchases('7508991717'));
    }

    public function test_small_typos_are_tolerated(): void
    {
        $this->assertSame(['S1'], $this->purchases('toyta camri'));
        $this->assertSame([], $this->purchases('zzzzqqqq'));
    }

    public function test_container_and_consignee_are_searchable(): void
    {
        $this->assertSame(['S1'], $this->purchases('skiu9056918'));
        $this->assertSame(['S2'], $this->purchases('النور'));
    }

    public function test_the_delivered_tab_searches_only_inside_the_delivered_stage(): void
    {
        $this->assertSame(['S2'], $this->deliveries('salam'));
        $this->assertSame([], $this->deliveries('toyota'));
    }
}
