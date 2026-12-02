<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\Shipment;
use App\Models\PodPhoto;
use App\Models\IarDocument;
use App\Models\School;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index()
    {
        // KPI Stat Cards matching draft.pdf & chapterprogress.pdf
        $totalDeliveries = Delivery::count();
        $completedDeliveries = Delivery::where('delivery_status', 'Completed')->count();
        $inTransitDeliveries = Delivery::where('delivery_status', 'In-Transit')->count();
        $pendingPodAudit = PodPhoto::where('audit_status', 'Pending Review')->count();
        $pendingIarHandover = IarDocument::whereIn('status', ['Signed at School', 'In-Transit'])->count();

        // Regional delivery progress breakdown
        $regionalProgress = School::selectRaw('region, count(deliveries.id) as total, sum(case when deliveries.delivery_status = "Completed" then 1 else 0 end) as completed')
            ->leftJoin('deliveries', 'schools.id', '=', 'deliveries.school_id')
            ->groupBy('region')
            ->get();

        // Recent activity feed
        $recentDeliveries = Delivery::with(['school', 'shipment.driver'])
            ->latest('updated_at')
            ->take(6)
            ->get();

        return view('dashboard.index', compact(
            'totalDeliveries',
            'completedDeliveries',
            'inTransitDeliveries',
            'pendingPodAudit',
            'pendingIarHandover',
            'regionalProgress',
            'recentDeliveries'
        ));
    }
}
