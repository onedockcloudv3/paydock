<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\BusinessController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\SalesController;
use Illuminate\Support\Facades\Route;

Route::get('/v1/status', fn () => response()->json([
    'product' => 'Paydock',
    'publisher' => 'DOS — Digital Origin Studios',
    'status' => 'operational',
    'phase' => 2,
    'api_version' => 'v1',
]));

Route::prefix('v1')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/password/forgot', [PasswordResetController::class, 'requestLink'])->middleware('throttle:5,1');
    Route::post('/password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');
    Route::post('/invitations/accept', [StaffController::class, 'accept'])->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/sales', [SalesController::class, 'index']);
        Route::post('/sales', [SalesController::class, 'store']);
        Route::get('/sales/{order}', [SalesController::class, 'show']);
        Route::post('/products', [ProductController::class, 'store']);
        Route::put('/products/{product}', [ProductController::class, 'update']);
        Route::get('/inventory', [InventoryController::class, 'index']);
        Route::post('/inventory/adjustments', [InventoryController::class, 'adjust']);
        Route::get('/inventory/movements', [InventoryController::class, 'movements']);
        Route::get('/business', [BusinessController::class, 'show']);
        Route::put('/business', [BusinessController::class, 'update']);
        Route::get('/branches', [BranchController::class, 'index']);
        Route::post('/branches', [BranchController::class, 'store']);
        Route::put('/branches/{branch}', [BranchController::class, 'update']);
        Route::get('/staff', [StaffController::class, 'index']);
        Route::post('/staff/invitations', [StaffController::class, 'invite'])->middleware('throttle:10,1');
        Route::patch('/staff/{staff}', [StaffController::class, 'update']);
        Route::delete('/staff/invitations/{invitation}', [StaffController::class, 'revokeInvitation']);
        Route::get('/permissions/me', [PermissionController::class, 'mine']);
        Route::get('/permissions', [PermissionController::class, 'show']);
        Route::put('/permissions', [PermissionController::class, 'update']);
    });
});
