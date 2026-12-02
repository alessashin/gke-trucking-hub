<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use Illuminate\Http\Request;

class PdfCollageController extends Controller
{
    public function generate($delivery_id)
    {
        $delivery = Delivery::with(['school', 'shipment.driver', 'podPhotos', 'signature', 'iarDocument'])
            ->findOrFail($delivery_id);

        return view('reports.pdf-collage', compact('delivery'));
    }

    public function download($delivery_id)
    {
        $delivery = Delivery::with(['school', 'shipment.driver', 'podPhotos', 'signature', 'iarDocument'])
            ->findOrFail($delivery_id);

        // In a full dompdf environment, this renders stream or download
        return view('reports.pdf-collage', [
            'delivery' => $delivery,
            'is_download' => true
        ]);
    }
}
