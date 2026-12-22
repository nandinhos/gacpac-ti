<?php

use App\Http\Controllers\AssetController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustodyLogController;
use App\Http\Controllers\InventoryRecordController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SectorController;
use App\Http\Controllers\UserController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('health', function () {
    return response()->json(['status' => 'ok', 'timestamp' => now()]);
});

// Authentication routes
Route::post('login', [AuthController::class, 'login'])
    ->middleware('throttle:6,1');

// Protected routes (authentication required)
Route::name('api.')->middleware(['auth:sanctum', 'throttle:api'])->group(function () {

    // Auth management
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('me', function (Request $request) {
        return new UserResource($request->user()->load('sector'));
    })->name('me');

    // Assets
    Route::apiResource('assets', AssetController::class);
    Route::get('assets/qr/{qrCode}', [AssetController::class, 'getByQrCode'])->name('assets.by-qr');
    Route::get('assets/utils/next-qr-code', [AssetController::class, 'nextQrCode'])->name('assets.next-qr');

    // Sectors
    Route::apiResource('sectors', SectorController::class);

    // Categories
    Route::apiResource('categories', CategoryController::class);

    // Users
    Route::apiResource('users', UserController::class);
    Route::get('users/active', [UserController::class, 'active'])->name('users.active');
    Route::get('users/sector/{sectorId}', [UserController::class, 'bySector'])->name('users.by-sector');

    // Maintenance (nested resource)
    Route::apiResource('assets/{asset}/maintenance', MaintenanceController::class)
        ->parameters(['maintenance' => 'maintenanceRecord']);
    Route::get('maintenance/upcoming', [MaintenanceController::class, 'upcoming'])->name('maintenance.upcoming');

    // Custody
    Route::apiResource('custody', CustodyLogController::class)
        ->parameters(['custody' => 'custodyLog']);
    Route::put('custody/{custodyLog}/checkin', [CustodyLogController::class, 'checkin'])->name('custody.checkin');
    Route::get('custody/utils/next-number', [CustodyLogController::class, 'nextNumber'])->name('custody.next-number');

    // Inventory
    Route::apiResource('inventory', InventoryRecordController::class);
    Route::put('inventory/{inventoryRecord}/complete', [InventoryRecordController::class, 'complete'])->name('inventory.complete');
    Route::put('inventory/{inventoryRecord}/reopen', [InventoryRecordController::class, 'reopen'])->name('inventory.reopen');

    // Notifications
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::patch('notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::patch('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
});
