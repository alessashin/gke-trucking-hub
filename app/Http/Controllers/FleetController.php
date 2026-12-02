<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Shipment;
use Illuminate\Http\Request;

class FleetController extends Controller
{
    public function index()
    {
        // 8 Vehicles matching draft.pdf
        $vehicles = [
            ['id' => 'TRK-001', 'plate' => 'ABC-1234', 'type' => 'Refrigerated Truck', 'status' => 'Active', 'driver' => 'Ramon Dela Cruz', 'model' => '2021 Isuzu ELF', 'capacity' => '8,000 kg', 'mileage' => '142,500 km', 'fuel' => 72, 'speed' => '67 km/h'],
            ['id' => 'TRK-002', 'plate' => 'XYZ-5678', 'type' => 'Wing Van', 'status' => 'Active', 'driver' => 'Jose Reyes', 'model' => '2020 Hino 500', 'capacity' => '12,000 kg', 'mileage' => '98,700 km', 'fuel' => 55, 'speed' => '80 km/h'],
            ['id' => 'TRK-003', 'plate' => 'DEF-9012', 'type' => 'Flatbed Truck', 'status' => 'Needs Attention', 'driver' => 'Mark Santos', 'model' => '2019 Mitsubishi FE', 'capacity' => '10,000 kg', 'mileage' => '210,300 km', 'fuel' => 48, 'speed' => '0 km/h'],
            ['id' => 'TRK-004', 'plate' => 'GHI-3456', 'type' => 'Closed Van', 'status' => 'Active', 'driver' => 'Pedro Garcia', 'model' => '2022 Toyota Dyna', 'capacity' => '6,000 kg', 'mileage' => '55,400 km', 'fuel' => 61, 'speed' => '92 km/h'],
            ['id' => 'TRK-005', 'plate' => 'JKL-7890', 'type' => 'Cargo Truck', 'status' => 'Idle', 'driver' => 'Luis Fernandez', 'model' => '2023 Isuzu NPR', 'capacity' => '9,000 kg', 'mileage' => '21,000 km', 'fuel' => 90, 'speed' => '0 km/h'],
            ['id' => 'TRK-006', 'plate' => 'MNO-1234', 'type' => 'Heavy Freight Tanker', 'status' => 'Active', 'driver' => 'Antonio Cruz', 'model' => '2020 Hino 700', 'capacity' => '15,000 kg', 'mileage' => '175,200 km', 'fuel' => 44, 'speed' => '58 km/h'],
            ['id' => 'TRK-007', 'plate' => 'PQR-5678', 'type' => 'Wing Van', 'status' => 'Loading', 'driver' => 'Eduardo Lim', 'model' => '2021 Hino 300', 'capacity' => '11,000 kg', 'mileage' => '63,800 km', 'fuel' => 85, 'speed' => '0 km/h'],
            ['id' => 'TRK-008', 'plate' => 'STU-9012', 'type' => 'Refrigerated Truck', 'status' => 'Loading', 'driver' => 'Roberto Villanueva', 'model' => '2022 Isuzu ELF', 'capacity' => '8,000 kg', 'mileage' => '38,200 km', 'fuel' => 78, 'speed' => '0 km/h'],
        ];

        return view('fleet.index', compact('vehicles'));
    }

    public function drivers()
    {
        $drivers = User::where('role', 'Driver')->with('assignedShipments')->get();
        return view('fleet.drivers', compact('drivers'));
    }
}
