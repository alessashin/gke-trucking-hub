<?php

namespace App\Http\Controllers;

use App\Models\IarDocument;
use App\Models\IarCustodyLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class IarTrackingController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->get('status', 'All');
        $query = IarDocument::with(['delivery.school', 'delivery.shipment.driver', 'custodyLogs.transferredBy']);

        if ($status !== 'All') {
            $query->where('status', $status);
        }

        $iarDocuments = $query->latest()->get();

        $stats = [
            'total' => IarDocument::count(),
            'signed_at_school' => IarDocument::where('status', 'Signed at School')->count(),
            'in_transit' => IarDocument::where('status', 'In-Transit')->count(),
            'received_at_warehouse' => IarDocument::where('status', 'Received at Warehouse')->count(),
            'submitted_to_deped' => IarDocument::where('status', 'Submitted to DepEd')->count(),
        ];

        return view('iar-custody.index', compact('iarDocuments', 'stats', 'status'));
    }

    public function show($iar_id)
    {
        $iar = IarDocument::with(['delivery.school', 'delivery.shipment.driver', 'custodyLogs.transferredBy', 'custodyLogs.receivedBy'])->findOrFail($iar_id);
        return view('iar-custody.show', compact('iar'));
    }

    public function recordHandoff(Request $request, $iar_id)
    {
        $iar = IarDocument::findOrFail($iar_id);
        $newStatus = $request->input('status');
        $location = $request->input('to_location');
        $condition = $request->input('condition', 'Complete Wet-Ink');
        $remarks = $request->input('remarks');

        $iar->update([
            'status' => $newStatus,
            'current_location' => $location,
            'current_holder_name' => Auth::user()->name ?? 'GKE Custody Officer',
            'warehouse_received_date' => $newStatus === 'Received at Warehouse' ? now() : $iar->warehouse_received_date,
            'deped_submitted_date' => $newStatus === 'Submitted to DepEd' ? now() : $iar->deped_submitted_date,
        ]);

        IarCustodyLog::create([
            'iar_document_id' => $iar->id,
            'transferred_by_user_id' => Auth::id() ?? 1,
            'received_by_user_id' => null,
            'stage' => match ($newStatus) {
                'In-Transit' => 'Transit Custody',
                'Received at Warehouse' => 'Warehouse Check-in',
                'Submitted to DepEd' => 'DepEd Transmittal',
                default => 'School Handover'
            },
            'from_location' => $iar->current_location,
            'to_location' => $location,
            'condition' => $condition,
            'handoff_time' => now(),
            'remarks' => $remarks,
        ]);

        return redirect()->back()->with('success', "IAR #{$iar->iar_number} custody transitioned to '{$newStatus}'.");
    }
}
