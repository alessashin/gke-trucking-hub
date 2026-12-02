<?php

namespace App\Http\Controllers;

use App\Models\School;
use Illuminate\Http\Request;

class SchoolDirectoryController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->get('search');
        $region = $request->get('region');

        $query = School::query();

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('school_name', 'like', "%{$search}%")
                  ->orWhere('school_id', 'like', "%{$search}%")
                  ->orWhere('municipality', 'like', "%{$search}%")
                  ->orWhere('division', 'like', "%{$search}%");
            });
        }

        if ($region && $region !== 'All') {
            $query->where('region', $region);
        }

        $schools = $query->orderBy('school_name')->paginate(15);
        $regions = School::select('region')->distinct()->pluck('region');

        return view('schools.index', compact('schools', 'regions'));
    }

    public function show($id)
    {
        $school = School::with(['deliveries.shipment.driver', 'deliveries.podPhotos'])->findOrFail($id);
        return view('schools.show', compact('school'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'school_id' => 'required|unique:schools,school_id',
            'school_name' => 'required|string|max:200',
            'region' => 'required|string',
            'division' => 'required|string',
            'municipality' => 'required|string',
            'barangay' => 'required|string',
            'complete_address' => 'required|string',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'contact_person' => 'required|string',
            'contact_number' => 'nullable|string',
        ]);

        School::create($validated);
        return redirect()->route('schools.index')->with('success', 'DepEd school added successfully.');
    }
}
