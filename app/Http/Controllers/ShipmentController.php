<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Models\Delivery;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;

class ShipmentController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->get('status');
        $query = Shipment::with(['driver', 'dispatcher', 'deliveries.school']);

        if ($status && $status !== 'All') {
            $query->where('status', $status);
        }

        $shipments = $query->latest()->get();
        $totalCount = Shipment::count();
        $deliveredCount = Shipment::where('status', 'Completed')->count();
        $inTransitCount = Shipment::where('status', 'In-Transit')->count();
        $delayedCount = Shipment::where('status', 'Delayed')->count();

        return view('shipments.index', compact(
            'shipments',
            'totalCount',
            'deliveredCount',
            'inTransitCount',
            'delayedCount'
        ));
    }

    public function show($id)
    {
        $shipment = Shipment::with(['driver', 'dispatcher', 'deliveries.school', 'deliveries.podPhotos', 'deliveries.iarDocument'])->findOrFail($id);
        return view('shipments.show', compact('shipment'));
    }

    public function updateStatus(Request $request, $id)
    {
        $shipment = Shipment::findOrFail($id);
        $shipment->update([
            'status' => $request->input('status')
        ]);
        return redirect()->back()->with('success', 'Shipment status updated successfully.');
    }
}
