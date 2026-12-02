<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Models\Delivery;
use Illuminate\Http\Request;

class LiveTrackingController extends Controller
{
    public function index()
    {
        $activeShipments = Shipment::with(['driver', 'deliveries.school'])
            ->whereIn('status', ['In-Transit', 'Delayed', 'Loading'])
            ->get();

        return view('tracking.index', compact('activeShipments'));
    }

    public function show($tracking_number)
    {
        $shipment = Shipment::with(['driver', 'deliveries.school', 'deliveries.podPhotos'])
            ->where('tracking_number', $tracking_number)
            ->firstOrFail();

        return view('tracking.show', compact('shipment'));
    }
}
