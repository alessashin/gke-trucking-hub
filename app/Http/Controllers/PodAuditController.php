<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\PodPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PodAuditController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->get('audit_status', 'Pending Review');

        $query = Delivery::with(['school', 'shipment.driver', 'podPhotos', 'signature', 'iarDocument']);

        if ($status !== 'All') {
            $query->whereHas('podPhotos', function ($q) use ($status) {
                $q->where('audit_status', $status);
            });
        }

        $deliveries = $query->latest()->get();

        $stats = [
            'total' => PodPhoto::count(),
            'approved' => PodPhoto::where('audit_status', 'Approved')->count(),
            'pending' => PodPhoto::where('audit_status', 'Pending Review')->count(),
            'rejected' => PodPhoto::where('audit_status', 'Rejected for Re-take')->count(),
        ];

        return view('pod-audit.index', compact('deliveries', 'stats', 'status'));
    }

    public function show($delivery_id)
    {
        $delivery = Delivery::with(['school', 'shipment.driver', 'podPhotos', 'signature', 'iarDocument'])->findOrFail($delivery_id);
        return view('pod-audit.show', compact('delivery'));
    }

    public function reviewPhoto(Request $request, $photo_id)
    {
        $photo = PodPhoto::findOrFail($photo_id);
        $action = $request->input('action'); // 'Approved' or 'Rejected for Re-take'
        $reason = $request->input('rejection_reason');

        $photo->update([
            'audit_status' => $action,
            'rejection_reason' => $action === 'Rejected for Re-take' ? $reason : null,
            'audited_by' => Auth::id() ?? 1,
            'audited_at' => now(),
        ]);

        // Check if all 4 photos for this delivery are now approved
        $delivery = $photo->delivery;
        $approvedCount = $delivery->podPhotos()->where('audit_status', 'Approved')->count();
        if ($approvedCount === 4 && $delivery->delivery_status !== 'Completed') {
            $delivery->update(['delivery_status' => 'Completed']);
        }

        return redirect()->back()->with('success', "Slot {$photo->slot_number} marked as {$action}.");
    }
}
