<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Http\Request;

class DriverApiController extends Controller
{
    public function getOfflineManifest($driver_id)
    {
        $driver = User::findOrFail($driver_id);
        $shipment = Shipment::with([
            'deliveries' => function ($q) {
                $q->orderBy('stop_order');
            },
            'deliveries.school',
            'deliveries.podPhotos',
            'deliveries.signature',
            'deliveries.iarDocument'
        ])
        ->where('driver_id', $driver_id)
        ->whereIn('status', ['In-Transit', 'Pending', 'Loading', 'Delayed'])
        ->first();

        return response()->json([
            'driver' => [
                'id' => $driver->id,
                'name' => $driver->name,
                'phone' => $driver->phone,
                'license_no' => $driver->license_no,
            ],
            'manifest' => $shipment,
            'cached_at' => now()->toIso8601String(),
        ]);
    }
}
