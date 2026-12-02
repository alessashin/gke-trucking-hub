<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LiveTrackingController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\SchoolDirectoryController;
use App\Http\Controllers\PodAuditController;
use App\Http\Controllers\IarTrackingController;
use App\Http\Controllers\PdfCollageController;
use App\Http\Controllers\FleetController;
use App\Http\Controllers\FieldDriverController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return redirect()->route('dashboard');
});

// 1. Regional Delivery Dashboard
Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

// 2. Live Map & Fleet Routing
Route::get('/tracking', [LiveTrackingController::class, 'index'])->name('tracking.index');
Route::get('/tracking/{tracking_number}', [LiveTrackingController::class, 'show'])->name('tracking.show');

// 3. Deliveries & Shipments
Route::get('/shipments', [ShipmentController::class, 'index'])->name('shipments.index');
Route::get('/shipments/{id}', [ShipmentController::class, 'show'])->name('shipments.show');
Route::post('/shipments', [ShipmentController::class, 'store'])->name('shipments.store');
Route::put('/shipments/{id}/status', [ShipmentController::class, 'updateStatus'])->name('shipments.update-status');

// 4. DepEd Master School Directory
Route::get('/schools', [SchoolDirectoryController::class, 'index'])->name('schools.index');
Route::get('/schools/{id}', [SchoolDirectoryController::class, 'show'])->name('schools.show');
Route::post('/schools', [SchoolDirectoryController::class, 'store'])->name('schools.store');

// 5. Proof-of-Delivery (POD) Audit Review Desk
Route::get('/pod-audit', [PodAuditController::class, 'index'])->name('pod-audit.index');
Route::get('/pod-audit/{delivery_id}', [PodAuditController::class, 'show'])->name('pod-audit.show');
Route::post('/pod-audit/{photo_id}/review', [PodAuditController::class, 'reviewPhoto'])->name('pod-audit.review');

// 6. Physical IAR Chain-of-Custody Tracker
Route::get('/iar-custody', [IarTrackingController::class, 'index'])->name('iar-custody.index');
Route::get('/iar-custody/{iar_id}', [IarTrackingController::class, 'show'])->name('iar-custody.show');
Route::post('/iar-custody/{iar_id}/handoff', [IarTrackingController::class, 'recordHandoff'])->name('iar-custody.handoff');

// 7. 1-Click 4-Photo PDF Collage Generator (DepEd Standard Clearance)
Route::get('/reports/pdf-collage/{delivery_id}', [PdfCollageController::class, 'generate'])->name('reports.pdf-collage');
Route::get('/reports/pdf-collage/{delivery_id}/download', [PdfCollageController::class, 'download'])->name('reports.pdf-collage.download');

// 8. Drivers & Fleet Vehicles
Route::get('/fleet', [FleetController::class, 'index'])->name('fleet.index');
Route::get('/drivers', [FleetController::class, 'drivers'])->name('fleet.drivers');

// 9. Mobile Field Driver View (Offline-First PWA)
Route::get('/driver/pwa', [FieldDriverController::class, 'index'])->name('driver.pwa');
Route::get('/driver/manifest/{driver_id}', [FieldDriverController::class, 'manifest'])->name('driver.manifest');
