<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_needs_a_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/')->assertOk();
    }
}
