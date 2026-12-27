<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'product' => 'Paydock',
    'publisher' => 'DOS — Digital Origin Studios',
    'message' => 'Paydock API. Use /api/v1/status for service status.',
]));
