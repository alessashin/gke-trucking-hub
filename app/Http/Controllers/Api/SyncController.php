<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\PodPhoto;
use App\Models\Signature;
use App\Models\IarDocument;
use App\Models\IarCustodyLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SyncController extends Controller
{
    public function syncPod(Request $request)
    {
        $payload = $request->validate([
            'delivery_id' => 'required|exists:deliveries,id',
            'slot_number' => 'required|integer|between:1,4',
            'slot_label' => 'required|string',
            'watermarked_image_base64' => 'required|string',
            'capture_lat' => 'required|numeric',
            'capture_lng' => 'required|numeric',
            'gps_accuracy_meters' => 'nullable|numeric',
            'captured_at' => 'required|date',
            'signature_base64' => 'nullable|string',
            'signer_name' => 'nullable|string',
            'signer_title' => 'nullable|string',
        ]);

        $delivery = Delivery::findOrFail($payload['delivery_id']);

        // Save watermarked photo
        $imageData = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $payload['watermarked_image_base64']));
        $filename = "pod/watermarked_{$delivery->id}_slot{$payload['slot_number']}_" . time() . ".jpg";
        Storage::disk('public')->put($filename, $imageData);

        // Upsert photo slot
        $photo = PodPhoto::updateOrCreate(
            [
                'delivery_id' => $delivery->id,
                'slot_number' => $payload['slot_number'],
            ],
            [
                'slot_label' => $payload['slot_label'],
                'watermarked_path' => $filename,
                'capture_lat' => $payload['capture_lat'],
                'capture_lng' => $payload['capture_lng'],
                'gps_accuracy_meters' => $payload['gps_accuracy_meters'] ?? 5.0,
                'captured_at' => $payload['captured_at'],
                'audit_status' => 'Pending Review',
            ]
        );

        // If signature included
        if (!empty($payload['signature_base64'])) {
            $sigData = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $payload['signature_base64']));
            $sigFile = "signatures/sig_{$delivery->id}_" . time() . ".png";
            Storage::disk('public')->put($sigFile, $sigData);

            Signature::updateOrCreate(
                ['delivery_id' => $delivery->id],
                [
                    'signer_name' => $payload['signer_name'] ?? 'Authorized School Official',
                    'signer_title' => $payload['signer_title'] ?? 'School Property Custodian',
                    'signature_path' => $sigFile,
                    'signed_at' => $payload['captured_at'],
                    'signature_lat' => $payload['capture_lat'],
                    'signature_lng' => $payload['capture_lng'],
                ]
            );
        }

        // Check if all 4 slots are present, transition delivery status to Delivered
        $slotsCount = $delivery->podPhotos()->count();
        if ($slotsCount >= 4 && $delivery->delivery_status === 'In-Transit') {
            $delivery->update([
                'delivery_status' => 'Delivered',
                'delivered_at' => now(),
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => "POD Slot {$payload['slot_number']} synced successfully.",
            'photo_id' => $photo->id,
            'delivery_status' => $delivery->fresh()->delivery_status,
        ]);
    }

    public function syncIarHandoff(Request $request)
    {
        $payload = $request->validate([
            'iar_number' => 'required|string',
            'status' => 'required|string',
            'to_location' => 'required|string',
            'condition' => 'required|string',
            'remarks' => 'nullable|string',
        ]);

        $iar = IarDocument::where('iar_number', $payload['iar_number'])->firstOrFail();
        $iar->update([
            'status' => $payload['status'],
            'current_location' => $payload['to_location'],
        ]);

        IarCustodyLog::create([
            'iar_document_id' => $iar->id,
            'transferred_by_user_id' => 1,
            'stage' => 'Transit Custody',
            'from_location' => $iar->current_location,
            'to_location' => $payload['to_location'],
            'condition' => $payload['condition'],
            'handoff_time' => now(),
            'remarks' => $payload['remarks'] ?? 'Offline sync handoff',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => "IAR {$payload['iar_number']} status synced."
        ]);
    }
}
