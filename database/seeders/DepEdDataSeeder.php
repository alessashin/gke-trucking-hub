<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;

class DepEdDataSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed Users
        $now = Carbon::now();
        $adminId = DB::table('users')->insertGetId([
            'name' => 'Asshlene Nicole Albaño',
            'email' => 'admin@gketrucking.com',
            'password' => Hash::make('password123'),
            'role' => 'Admin',
            'phone' => '09950030850',
            'status' => 'Active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $dispatcherId = DB::table('users')->insertGetId([
            'name' => 'Rolando Buya',
            'email' => 'dispatcher@gketrucking.com',
            'password' => Hash::make('password123'),
            'role' => 'Dispatcher',
            'phone' => '09173391108',
            'status' => 'Active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $supervisorId = DB::table('users')->insertGetId([
            'name' => 'Ed Embalsado',
            'email' => 'warehouse@gketrucking.com',
            'password' => Hash::make('password123'),
            'role' => 'Warehouse Supervisor',
            'phone' => '09182345678',
            'status' => 'Active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $driver1 = DB::table('users')->insertGetId([
            'name' => 'Ramon Dela Cruz',
            'email' => 'ramon.delacruz@gketrucking.com',
            'password' => Hash::make('password123'),
            'role' => 'Driver',
            'phone' => '09171234567',
            'license_no' => 'NCR-2021-001',
            'status' => 'On-Trip',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $driver2 = DB::table('users')->insertGetId([
            'name' => 'Jose Reyes',
            'email' => 'jose.reyes@gketrucking.com',
            'password' => Hash::make('password123'),
            'role' => 'Driver',
            'phone' => '09182345678',
            'license_no' => 'NCR-2020-002',
            'status' => 'On-Trip',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $driver3 = DB::table('users')->insertGetId([
            'name' => 'Mark Santos',
            'email' => 'mark.santos@gketrucking.com',
            'password' => Hash::make('password123'),
            'role' => 'Driver',
            'phone' => '09193456789',
            'license_no' => 'NCR-2019-003',
            'status' => 'On-Trip',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $driver4 = DB::table('users')->insertGetId([
            'name' => 'Pedro Garcia',
            'email' => 'pedro.garcia@gketrucking.com',
            'password' => Hash::make('password123'),
            'role' => 'Driver',
            'phone' => '09204567890',
            'license_no' => 'NCR-2022-004',
            'status' => 'Active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 2. Seed DepEd Schools
        $schoolsData = [
            [
                'school_id' => '119842',
                'school_name' => 'Naga National High School',
                'region' => 'Region VII (Central Visayas)',
                'division' => 'City of Naga Division',
                'municipality' => 'City of Naga',
                'barangay' => 'East Poblacion',
                'complete_address' => 'National Highway, East Poblacion, City of Naga, Cebu',
                'latitude' => 10.2078420,
                'longitude' => 123.7541200,
                'contact_person' => 'Dr. Maria Elena Santos (Principal IV)',
                'contact_number' => '0917-889-1234',
            ],
            [
                'school_id' => '119843',
                'school_name' => 'Talisay City National High School',
                'region' => 'Region VII (Central Visayas)',
                'division' => 'Talisay City Division',
                'municipality' => 'Talisay City',
                'barangay' => 'Poblacion',
                'complete_address' => 'F.H. Garces St., Poblacion, Talisay City, Cebu',
                'latitude' => 10.2587120,
                'longitude' => 123.8456320,
                'contact_person' => 'Engr. Roberto M. Tan (Property Custodian)',
                'contact_number' => '0918-776-5432',
            ],
            [
                'school_id' => '303012',
                'school_name' => 'Abellana National School',
                'region' => 'Region VII (Central Visayas)',
                'division' => 'Cebu City Division',
                'municipality' => 'Cebu City',
                'barangay' => 'Sambag I',
                'complete_address' => 'Osmeña Blvd, Sambag I, Cebu City, Cebu',
                'latitude' => 10.3128450,
                'longitude' => 123.8931450,
                'contact_person' => 'Mrs. Cynthia Villarosa (Supply Officer III)',
                'contact_number' => '0922-334-9988',
            ],
            [
                'school_id' => '302981',
                'school_name' => 'Digos City National High School',
                'region' => 'Region XI (Davao Region)',
                'division' => 'Digos City Division',
                'municipality' => 'Digos City',
                'barangay' => 'Rizal Avenue',
                'complete_address' => 'Rizal Avenue, Zone II, Digos City, Davao del Sur',
                'latitude' => 6.7495200,
                'longitude' => 125.3571400,
                'contact_person' => 'Mr. Eduard Pulvera (School Head)',
                'contact_number' => '0920-555-4321',
            ],
            [
                'school_id' => '129801',
                'school_name' => 'Bansalan National High School',
                'region' => 'Region XI (Davao Region)',
                'division' => 'Davao del Sur Division',
                'municipality' => 'Bansalan',
                'barangay' => 'Poblacion Dos',
                'complete_address' => 'Viola St., Poblacion Dos, Bansalan, Davao del Sur',
                'latitude' => 6.7865300,
                'longitude' => 125.2154200,
                'contact_person' => 'Ms. Jessa Mae Perez (Property Custodian)',
                'contact_number' => '0921-998-1122',
            ],
            [
                'school_id' => '303024',
                'school_name' => 'Mandaue City Comprehensive NHS',
                'region' => 'Region VII (Central Visayas)',
                'division' => 'Mandaue City Division',
                'municipality' => 'Mandaue City',
                'barangay' => 'Centro',
                'complete_address' => 'Plaridel St, Centro, Mandaue City, Cebu',
                'latitude' => 10.3341200,
                'longitude' => 123.9412300,
                'contact_person' => 'Mr. Danilo Cortes (Principal II)',
                'contact_number' => '0933-445-5667',
            ],
        ];

        $schoolIds = [];
        foreach ($schoolsData as $sch) {
            $sch['created_at'] = $now;
            $sch['updated_at'] = $now;
            $schoolIds[] = DB::table('schools')->insertGetId($sch);
        }

        // 3. Seed Shipments
        $shipment1 = DB::table('shipments')->insertGetId([
            'tracking_number' => 'GKE-2026-00124',
            'batch_number' => 'DEPED-VII-BATCH-04',
            'driver_id' => $driver1,
            'dispatcher_id' => $dispatcherId,
            'vehicle_plate' => 'TRK-001 (ABC-1234)',
            'vehicle_type' => 'Refrigerated & Closed Wing Van',
            'origin_hub' => 'Cebu Central Logistics Terminal',
            'status' => 'In-Transit',
            'dispatch_date' => Carbon::now()->subDays(2)->toDateString(),
            'estimated_completion' => Carbon::now()->addDay()->toDateString(),
            'remarks' => 'High-priority DepEd Computer Packages & Math Laboratory Equipment',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $shipment2 = DB::table('shipments')->insertGetId([
            'tracking_number' => 'GKE-2026-00125',
            'batch_number' => 'DEPED-VII-BATCH-05',
            'driver_id' => $driver2,
            'dispatcher_id' => $dispatcherId,
            'vehicle_plate' => 'TRK-002 (XYZ-5678)',
            'vehicle_type' => '10-Wheeler Wing Van',
            'origin_hub' => 'Cebu Central Logistics Terminal',
            'status' => 'In-Transit',
            'dispatch_date' => Carbon::now()->subDay()->toDateString(),
            'estimated_completion' => Carbon::now()->addDays(2)->toDateString(),
            'remarks' => 'Textbooks and Science Apparatus Packages for Metro Cebu',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $shipment3 = DB::table('shipments')->insertGetId([
            'tracking_number' => 'GKE-2026-00089',
            'batch_number' => 'DEPED-XI-BATCH-01',
            'driver_id' => $driver3,
            'dispatcher_id' => $dispatcherId,
            'vehicle_plate' => 'TRK-003 (DEF-9012)',
            'vehicle_type' => 'Flatbed Cargo Truck',
            'origin_hub' => 'Davao Regional Distribution Hub',
            'status' => 'Delayed',
            'dispatch_date' => Carbon::now()->subDays(4)->toDateString(),
            'estimated_completion' => Carbon::now()->toDateString(),
            'remarks' => 'Delayed at Digos checkpoint due to heavy rains / road clearing',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $shipment4 = DB::table('shipments')->insertGetId([
            'tracking_number' => 'GKE-2026-00090',
            'batch_number' => 'DEPED-VII-BATCH-03',
            'driver_id' => $driver4,
            'dispatcher_id' => $dispatcherId,
            'vehicle_plate' => 'TRK-004 (GHI-3456)',
            'vehicle_type' => 'Closed Van',
            'origin_hub' => 'Cebu Central Logistics Terminal',
            'status' => 'Completed',
            'dispatch_date' => Carbon::now()->subDays(7)->toDateString(),
            'estimated_completion' => Carbon::now()->subDays(3)->toDateString(),
            'remarks' => 'Fully delivered and all 4 POD photos audit approved.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 4. Seed Deliveries
        $delivery1 = DB::table('deliveries')->insertGetId([
            'shipment_id' => $shipment1,
            'school_id' => $schoolIds[0], // Naga National High School
            'stop_order' => 1,
            'cargo_description' => '25x DepEd DCP Laptops & Science Lab Kits',
            'total_packages' => 25,
            'total_weight_kg' => 380.50,
            'delivery_status' => 'Delivered',
            'arrived_at' => Carbon::now()->subHours(5),
            'delivered_at' => Carbon::now()->subHours(4),
            'recipient_name' => 'Dr. Maria Elena Santos',
            'recipient_designation' => 'Principal IV',
            'notes' => 'Boxes received in good order. Complete unboxing performed.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $delivery2 = DB::table('deliveries')->insertGetId([
            'shipment_id' => $shipment1,
            'school_id' => $schoolIds[1], // Talisay City NHS
            'stop_order' => 2,
            'cargo_description' => '40x Math & Science Manipulative Toolkits',
            'total_packages' => 40,
            'total_weight_kg' => 520.00,
            'delivery_status' => 'In-Transit',
            'arrived_at' => null,
            'delivered_at' => null,
            'recipient_name' => 'Engr. Roberto M. Tan',
            'recipient_designation' => 'Property Custodian',
            'notes' => 'Next stop on driver manifest.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $delivery3 = DB::table('deliveries')->insertGetId([
            'shipment_id' => $shipment4,
            'school_id' => $schoolIds[2], // Abellana National School
            'stop_order' => 1,
            'cargo_description' => '60x Senior High Science & Chemistry Lab Packages',
            'total_packages' => 60,
            'total_weight_kg' => 910.00,
            'delivery_status' => 'Completed',
            'arrived_at' => Carbon::now()->subDays(4)->setHour(10),
            'delivered_at' => Carbon::now()->subDays(4)->setHour(14),
            'recipient_name' => 'Mrs. Cynthia Villarosa',
            'recipient_designation' => 'Supply Officer III',
            'notes' => '100% verified and accepted.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $delivery4 = DB::table('deliveries')->insertGetId([
            'shipment_id' => $shipment3,
            'school_id' => $schoolIds[3], // Digos City NHS
            'stop_order' => 1,
            'cargo_description' => '30x Robotics Kits & Multimedia Projectors',
            'total_packages' => 30,
            'total_weight_kg' => 450.00,
            'delivery_status' => 'Inspection Pending',
            'arrived_at' => Carbon::now()->subHours(2),
            'delivered_at' => null,
            'recipient_name' => 'Mr. Eduard Pulvera',
            'recipient_designation' => 'School Head',
            'notes' => 'Vehicle on site, unloading in progress.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 5. Seed Mandatory 4 POD Photos for Delivery 1 (Naga NHS)
        $podPhotosData = [
            [
                'delivery_id' => $delivery1,
                'slot_number' => 1,
                'slot_label' => 'School Facade & DepEd Signage',
                'original_path' => 'pod/raw_slot1_119842.jpg',
                'watermarked_path' => 'pod/watermarked_slot1_119842.jpg',
                'capture_lat' => 10.207842,
                'capture_lng' => 123.754120,
                'gps_accuracy_meters' => 3.8,
                'captured_at' => Carbon::now()->subHours(5)->addMinutes(5),
                'audit_status' => 'Approved',
                'rejection_reason' => null,
                'audited_by' => $adminId,
                'audited_at' => Carbon::now()->subHours(3),
            ],
            [
                'delivery_id' => $delivery1,
                'slot_number' => 2,
                'slot_label' => 'Vehicle Arrival & Cargo Unloading',
                'original_path' => 'pod/raw_slot2_119842.jpg',
                'watermarked_path' => 'pod/watermarked_slot2_119842.jpg',
                'capture_lat' => 10.207842,
                'capture_lng' => 123.754120,
                'gps_accuracy_meters' => 4.1,
                'captured_at' => Carbon::now()->subHours(5)->addMinutes(18),
                'audit_status' => 'Approved',
                'rejection_reason' => null,
                'audited_by' => $adminId,
                'audited_at' => Carbon::now()->subHours(3),
            ],
            [
                'delivery_id' => $delivery1,
                'slot_number' => 3,
                'slot_label' => 'Equipment Staging & Physical Count',
                'original_path' => 'pod/raw_slot3_119842.jpg',
                'watermarked_path' => 'pod/watermarked_slot3_119842.jpg',
                'capture_lat' => 10.207842,
                'capture_lng' => 123.754120,
                'gps_accuracy_meters' => 4.5,
                'captured_at' => Carbon::now()->subHours(4)->addMinutes(30),
                'audit_status' => 'Approved',
                'rejection_reason' => null,
                'audited_by' => $adminId,
                'audited_at' => Carbon::now()->subHours(3),
            ],
            [
                'delivery_id' => $delivery1,
                'slot_number' => 4,
                'slot_label' => 'Signed Physical IAR Document with School Head',
                'original_path' => 'pod/raw_slot4_119842.jpg',
                'watermarked_path' => 'pod/watermarked_slot4_119842.jpg',
                'capture_lat' => 10.207842,
                'capture_lng' => 123.754120,
                'gps_accuracy_meters' => 3.9,
                'captured_at' => Carbon::now()->subHours(4)->addMinutes(50),
                'audit_status' => 'Pending Review',
                'rejection_reason' => null,
                'audited_by' => null,
                'audited_at' => null,
            ],
        ];

        foreach ($podPhotosData as $pod) {
            $pod['created_at'] = $now;
            $pod['updated_at'] = $now;
            DB::table('pod_photos')->insert($pod);
        }

        // 6. Seed Signature for Delivery 1
        DB::table('signatures')->insert([
            'delivery_id' => $delivery1,
            'signer_name' => 'Dr. Maria Elena Santos',
            'signer_title' => 'Principal IV',
            'signature_path' => 'signatures/sig_del_1_119842.png',
            'signed_at' => Carbon::now()->subHours(4)->addMinutes(52),
            'signature_lat' => 10.207842,
            'signature_lng' => 123.754120,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 7. Seed Physical IAR Document for Delivery 1
        $iarId1 = DB::table('iar_documents')->insertGetId([
            'delivery_id' => $delivery1,
            'iar_number' => 'IAR-2026-DEPED-0941',
            'physical_barcode' => 'BAR-DEPED-0941-NAGA',
            'status' => 'In-Transit',
            'current_holder_name' => 'Ramon Dela Cruz (Driver)',
            'current_location' => 'Driver Document Pouch (TRK-001)',
            'school_signed_date' => Carbon::now()->subHours(4)->addMinutes(52),
            'warehouse_received_date' => null,
            'deped_submitted_date' => null,
            'scanned_copy_path' => 'iar/scans/iar_0941_signed.pdf',
            'remarks' => 'Wet-ink signatures completed by School Principal and Property Custodian.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 8. Seed IAR Custody Transfer Logs
        DB::table('iar_custody_logs')->insert([
            [
                'iar_document_id' => $iarId1,
                'transferred_by_user_id' => $driver1,
                'received_by_user_id' => $driver1,
                'stage' => 'School Handover',
                'from_location' => 'Naga National High School (Principal Office)',
                'to_location' => 'Driver Document Pouch (TRK-001)',
                'condition' => 'Complete Wet-Ink',
                'handoff_time' => Carbon::now()->subHours(4)->addMinutes(55),
                'remarks' => 'Original 3-copy carbonless IAR received and verified.',
                'created_at' => $now,
            ],
            [
                'iar_document_id' => $iarId1,
                'transferred_by_user_id' => $driver1,
                'received_by_user_id' => null,
                'stage' => 'Transit Custody',
                'from_location' => 'Naga National High School',
                'to_location' => 'En Route to Cebu Central Hub',
                'condition' => 'Complete Wet-Ink',
                'handoff_time' => Carbon::now()->subHours(3),
                'remarks' => 'Transit custody active under Ramon Dela Cruz.',
                'created_at' => $now,
            ],
        ]);

        // 9. Seed IAR Document for Delivery 3 (Completed)
        $iarId2 = DB::table('iar_documents')->insertGetId([
            'delivery_id' => $delivery3,
            'iar_number' => 'IAR-2026-DEPED-0812',
            'physical_barcode' => 'BAR-DEPED-0812-ABELLANA',
            'status' => 'Submitted to DepEd',
            'current_holder_name' => 'DepEd Cebu City Accounting Office',
            'current_location' => 'DepEd Division Office, Cebu City',
            'school_signed_date' => Carbon::now()->subDays(4),
            'warehouse_received_date' => Carbon::now()->subDays(3),
            'deped_submitted_date' => Carbon::now()->subDays(1),
            'scanned_copy_path' => 'iar/scans/iar_0812_completed.pdf',
            'remarks' => 'Billing clearance approved by DepEd Auditor.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('iar_custody_logs')->insert([
            [
                'iar_document_id' => $iarId2,
                'transferred_by_user_id' => $driver4,
                'received_by_user_id' => $supervisorId,
                'stage' => 'Warehouse Check-in',
                'from_location' => 'Driver Pouch',
                'to_location' => 'Cebu Central Warehouse Vault',
                'condition' => 'Complete Wet-Ink',
                'handoff_time' => Carbon::now()->subDays(3),
                'remarks' => 'Received by Warehouse Supervisor Ed Embalsado.',
                'created_at' => $now,
            ],
            [
                'iar_document_id' => $iarId2,
                'transferred_by_user_id' => $supervisorId,
                'received_by_user_id' => $adminId,
                'stage' => 'DepEd Transmittal',
                'from_location' => 'Cebu Central Warehouse Vault',
                'to_location' => 'DepEd Cebu City Division Accounting',
                'condition' => 'Complete Wet-Ink',
                'handoff_time' => Carbon::now()->subDays(1),
                'remarks' => 'Transmitted with 4-Photo Collage sheet for billing clearance.',
                'created_at' => $now,
            ],
        ]);
    }
}
