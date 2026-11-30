<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Models\VehicleAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class VehicleAttachmentController extends Controller
{
    public function store(Request $request, Vehicle $vehicle)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);
        $file = $data['file'];
        $vehicle->attachments()->create([
            'original_name' => $file->getClientOriginalName(),
            'path' => $file->store('vehicle-attachments/'.$vehicle->id),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
        ]);

        return back()->with('success', 'تم إرفاق الملف بالسيارة.');
    }

    public function show(Vehicle $vehicle, VehicleAttachment $attachment)
    {
        abort_unless($attachment->vehicle_id === $vehicle->id, 404);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Vehicle $vehicle, VehicleAttachment $attachment)
    {
        abort_unless($attachment->vehicle_id === $vehicle->id, 404);
        Storage::disk('local')->delete($attachment->path);
        $attachment->delete();

        return back()->with('success', 'تم حذف المرفق.');
    }
}
