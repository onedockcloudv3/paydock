<?php

use Illuminate\Support\Facades\Route;

Route::get('/v1/status', fn () => response()->json([
    'product' => 'Paydock',
    'publisher' => 'DOS — Digital Origin Studios',
    'status' => 'operational',
    'phase' => 1,
    'api_version' => 'v1',
]));

Route::middleware('auth:sanctum')->prefix('v1')->group(function (): void {
    Route::get('/me', fn (\Illuminate\Http\Request $request) => $request->user());
});
