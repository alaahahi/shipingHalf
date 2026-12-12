<?php

namespace App\Http\Middleware;

use App\Models\AppSetting;
use Closure;
use Illuminate\Http\Request;

class ApiTokenMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $stored = AppSetting::where('key', 'api_token')->value('value');

        if (! $stored || $request->bearerToken() !== $stored) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return $next($request);
    }
}
