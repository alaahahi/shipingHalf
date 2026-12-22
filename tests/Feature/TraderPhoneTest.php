<?php

namespace Tests\Feature;

use App\Models\Trader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A trader's phone can be saved on its own, e.g. from the WhatsApp step, without touching other fields. */
class TraderPhoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function save(Trader $trader, string $phone)
    {
        return $this->withHeader('Accept', 'application/json')->put('/traders/'.$trader->id.'/phone', ['phone' => $phone]);
    }

    public function test_phone_is_cleaned_and_saved_without_touching_the_rest(): void
    {
        $trader = Trader::create(['name' => 'SALAM JALAL', 'type' => 'trader', 'opening_balance' => 125]);

        $this->save($trader, '0750 123-4567')->assertOk()->assertJson(['phone' => '07501234567']);

        $trader->refresh();
        $this->assertSame('07501234567', $trader->phone);
        $this->assertSame('SALAM JALAL', $trader->name);
        $this->assertEquals(125, $trader->opening_balance);
    }

    public function test_international_format_and_arabic_digits_are_accepted(): void
    {
        $trader = Trader::create(['name' => 'T']);

        $this->save($trader, '+964 750 123 4567')->assertOk()->assertJson(['phone' => '+9647501234567']);
        $this->save($trader, '٠٧٥٠١٢٣٤٥٦٧')->assertOk()->assertJson(['phone' => '07501234567']);
    }

    public function test_an_invalid_number_is_rejected_and_the_old_one_kept(): void
    {
        $trader = Trader::create(['name' => 'T', 'phone' => '07501234567']);

        $this->save($trader, '12')->assertStatus(422);
        $this->save($trader, 'abc')->assertStatus(422);

        $this->assertSame('07501234567', $trader->refresh()->phone);
    }
}
