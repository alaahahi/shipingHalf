<?php

namespace App\Http\Controllers;

use App\Services\ImageKitService;

class ImageKitController extends Controller
{
    public function uploadAuth(ImageKitService $imageKit)
    {
        return response()->json($imageKit->uploadAuth());
    }
}
