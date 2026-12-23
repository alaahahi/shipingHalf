<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Container;
use App\Models\Vehicle;
use App\Models\VehicleAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VideoDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const VIDEO = 'https://ik.imagekit.io/demo/car.mp4';

    private const IMAGE = 'https://ik.imagekit.io/demo/car.jpg';

    private function vehicle(): Vehicle
    {
        return Vehicle::create(['stock_no' => 'A-1', 'vin' => 'VIN00000000000001', 'make' => 'Toyota', 'model' => 'Camry', 'status' => 'purchased']);
    }

    private function attach(Vehicle|Container $owner, string $url, string $mime)
    {
        return $owner->attachments()->create([
            'original_name' => basename($url), 'path' => 'imagekit:abc', 'mime_type' => $mime,
            'size' => 10, 'external' => true, 'external_file_id' => 'abc', 'external_url' => $url,
        ]);
    }

    public function test_a_vehicle_video_opens_as_the_original_file(): void
    {
        $vehicle = $this->vehicle();
        $video = $this->attach($vehicle, self::VIDEO, 'video/mp4');

        $this->actingAs(User::factory()->create())
            ->get("/vehicles/{$vehicle->id}/attachments/{$video->id}")
            ->assertRedirect(self::VIDEO.'?tr=orig-true');
    }

    public function test_an_image_link_is_not_changed(): void
    {
        $vehicle = $this->vehicle();
        $image = $this->attach($vehicle, self::IMAGE, 'image/jpeg');

        $this->actingAs(User::factory()->create())
            ->get("/vehicles/{$vehicle->id}/attachments/{$image->id}")
            ->assertRedirect(self::IMAGE);
    }

    public function test_a_container_video_opens_as_the_original_file_and_keeps_its_query(): void
    {
        $container = Container::create(['container_no' => 'TRKU4467035']);
        $video = $this->attach($container, self::VIDEO.'?updatedAt=1', 'video/quicktime');

        $this->actingAs(User::factory()->create())
            ->get("/containers/{$container->id}/attachments/{$video->id}")
            ->assertRedirect(self::VIDEO.'?updatedAt=1&tr=orig-true');
    }

    public function test_the_release_approvals_api_returns_the_original_video_link(): void
    {
        $vehicle = $this->vehicle();
        $vehicle->forceFill(['delivery_approved_at' => now()])->save();
        $this->attach($vehicle, self::VIDEO, 'video/mp4');
        AppSetting::create(['key' => 'api_token', 'value' => 'test-token']);

        $this->withToken('test-token')->getJson('/api/vehicles/release-approvals')
            ->assertOk()
            ->assertJsonPath('vehicles.0.attachments.0.url', self::VIDEO.'?tr=orig-true');
    }
}
