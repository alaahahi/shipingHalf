<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Trader;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseListSearchTest extends TestCase
{
    use RefreshDatabase;

    private const VINS = ['1FAGP8UH7S5115120', '3N1CN8EV7SL865980', '2C4RC1BG3TR230429', 'KMHLM4DJXSU167971'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $trader = Trader::create(['name' => 'SALAM JALAL']);
        $container = Container::create(['container_no' => 'SKIU9056918']);

        foreach (self::VINS as $index => $vin) {
            Vehicle::create(['stock_no' => 'V'.$index, 'vin' => $vin, 'make' => 'FORD', 'model' => 'TEST', 'status' => 'purchased', 'trader_id' => $trader->id, 'container_id' => $container->id]);
        }
    }

    private function headers(): array
    {
        $manifest = public_path('build/manifest.json');

        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => file_exists($manifest) ? hash_file('xxh128', $manifest) : '',
            'X-Inertia-Partial-Data' => 'purchases',
            'X-Inertia-Partial-Component' => 'Purchases/Index',
        ];
    }

    private function stocks(array $query): array
    {
        $rows = $this->get('/purchases?'.http_build_query($query), $this->headers())->assertOk()->json('props.purchases.data');

        return array_column($rows, 'stock_no');
    }

    public function test_several_vins_pasted_together_return_every_matching_car_in_pasted_order(): void
    {
        $pasted = self::VINS[2]."\n".self::VINS[0].' '.self::VINS[3];

        $this->assertSame(['V2', 'V0', 'V3'], $this->stocks(['search' => $pasted]));
        $this->assertSame(['V2', 'V0', 'V3'], $this->stocks(['search' => str_replace(["\n", ' '], ', ', $pasted)]));
    }

    public function test_an_unknown_vin_in_the_list_does_not_hide_the_known_ones(): void
    {
        $this->assertSame(['V1', 'V3'], $this->stocks(['search' => self::VINS[1].' 5YFBURHE5JP000000 '.self::VINS[3]]));
    }

    public function test_a_list_of_containers_works_the_same_way(): void
    {
        $this->assertSame(['V3', 'V2', 'V1', 'V0'], $this->stocks(['search' => 'SKIU9056918 ZZZZ1234567']));
    }

    public function test_ordinary_words_still_all_have_to_match(): void
    {
        $this->assertSame([], $this->stocks(['search' => 'ford 5YFBURHE5JP000000']));
    }

    public function test_searching_finds_a_car_whatever_its_status(): void
    {
        Vehicle::where('stock_no', 'V1')->update(['status' => 'in_container']);
        Vehicle::where('stock_no', 'V2')->update(['status' => 'sold']);

        $this->assertSame(['V3', 'V0'], $this->stocks([]));
        $this->assertSame(['V1'], $this->stocks(['search' => self::VINS[1]]));
        $this->assertSame(['V2'], $this->stocks(['search' => self::VINS[2]]));
    }

    public function test_searching_the_deleted_list_finds_a_deleted_car_whatever_its_status(): void
    {
        $car = Vehicle::where('stock_no', 'V1')->first();
        $car->update(['status' => 'in_container']);
        $car->delete();

        $this->assertSame([], $this->stocks(['deleted' => 1]));
        $this->assertSame(['V1'], $this->stocks(['deleted' => 1, 'search' => self::VINS[1]]));
    }
}
