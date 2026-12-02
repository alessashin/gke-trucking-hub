<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\DriverApiController;

/*
|--------------------------------------------------------------------------
| API Routes for Offline PWA Sync & Geolocation
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // Driver Offline Manifest Download
    Route::get('/manifest/{driver_id}', [DriverApiController::class, 'getOfflineManifest']);

    // Background Ingestion Sync Endpoint for Queued PODs & Photos
    Route::post('/sync/pod', [SyncController::class, 'syncPod']);

    // Batch IAR Scan Sync
    Route::post('/sync/iar-handoff', [SyncController::class, 'syncIarHandoff']);

    // Health & Sync Check
    Route::get('/ping', function () {
        return response()->json([
            'status' => 'online',
            'server_time' => now()->toIso8601String(),
            'hub' => 'GKE Cebu Central Hub'
        ]);
    });
});
