<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Models\VehicleAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use App\Services\ImageKitService;

class VehicleAttachmentController extends Controller
{
    public function storeLocal(Request $request, Vehicle $vehicle)
    {
        $file = $request->validate([
            'file' => ['required', 'file', 'max:102400',
                'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,text/plain'],
        ])['file'];

        $path = $file->store("vehicles/{$vehicle->id}", 'local');
        $vehicle->attachments()->create([
            'original_name' => $file->getClientOriginalName(),
            'path'          => $path,
            'mime_type'     => $file->getMimeType(),
            'size'          => $file->getSize(),
            'external'      => false,
        ]);

        return back()->with('success', 'تم إرفاق الملف بالسيارة.');
    }

    public function store(Request $request, Vehicle $vehicle, ImageKitService $imageKit)
    {
        $data = $request->validate([
            'file_id' => ['required', 'string', 'max:150'],
            'url' => ['required', 'url', 'starts_with:https://ik.imagekit.io/', 'max:2000'],
            'file_name' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'string', 'max:100', 'regex:/^(image\/(jpeg|png|webp|gif)|video\/(mp4|webm|quicktime))$/'],
            'size' => ['required', 'integer', 'min:1', 'max:104857600'],
        ]);
        $vehicle->attachments()->create([
            'original_name' => $data['file_name'], 'path' => 'imagekit:'.$data['file_id'],
            'mime_type' => $data['mime_type'], 'size' => $data['size'], 'external' => true,
            'external_file_id' => $data['file_id'], 'external_url' => $data['url'],
        ]);

        return back()->with('success', 'تم إرفاق الملف بالسيارة.');
    }

    public function show(Vehicle $vehicle, VehicleAttachment $attachment)
    {
        abort_unless($attachment->vehicle_id === $vehicle->id, 404);
        if ($attachment->external) return redirect()->away(ImageKitService::deliveryUrl($attachment->external_url, $attachment->mime_type));
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Vehicle $vehicle, VehicleAttachment $attachment)
    {
        abort_unless($attachment->vehicle_id === $vehicle->id, 404);
        if ($attachment->external && $attachment->external_file_id) {
            $privateKey = app(ImageKitService::class)->settings()['private_key'];
            if ($privateKey) {
                $response = Http::withBasicAuth($privateKey, '')->timeout(15)->delete('https://api.imagekit.io/v1/files/'.rawurlencode($attachment->external_file_id));
                abort_unless($response->successful() || $response->status() === 404, 502, 'تعذر حذف الملف من ImageKit؛ بقي المرفق في السجل.');
            }
        } else {
            Storage::disk('local')->delete($attachment->path);
        }
        $attachment->delete();

        return back()->with('success', 'تم حذف المرفق.');
    }
}
