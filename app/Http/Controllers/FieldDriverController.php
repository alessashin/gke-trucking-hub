<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Models\User;
use App\Models\Delivery;
use Illuminate\Http\Request;

class FieldDriverController extends Controller
{
    public function index(Request $request)
    {
        // Default to Driver Ramon Dela Cruz (ID: 4 or first driver)
        $driverId = $request->get('driver_id', 4);
        $driver = User::where('role', 'Driver')->find($driverId) ?? User::where('role', 'Driver')->first();

        $activeShipment = Shipment::with(['deliveries.school', 'deliveries.podPhotos', 'deliveries.signature', 'deliveries.iarDocument'])
            ->where('driver_id', $driver->id)
            ->whereIn('status', ['In-Transit', 'Pending', 'Loading', 'Delayed'])
            ->first();

        return view('driver.pwa', compact('driver', 'activeShipment'));
    }

    public function manifest($driver_id)
    {
        $driver = User::findOrFail($driver_id);
        $shipment = Shipment::with(['deliveries.school', 'deliveries.podPhotos', 'deliveries.signature', 'deliveries.iarDocument'])
            ->where('driver_id', $driver_id)
            ->latest()
            ->first();

        return response()->json([
            'driver' => $driver,
            'shipment' => $shipment
        ]);
    }
}
