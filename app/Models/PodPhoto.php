<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PodPhoto extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'delivery_id',
        'slot_number', // 1, 2, 3, 4
        'slot_label',  // 'School Gate / Signage', 'Unloading & Cargo Seal', 'Equipment Staging & Count', 'Signed IAR Turnover'
        'original_path',
        'watermarked_path',
        'capture_lat',
        'capture_lng',
        'gps_accuracy_meters',
        'captured_at',
        'audit_status', // 'Missing', 'Pending Review', 'Approved', 'Rejected for Re-take'
        'rejection_reason',
        'audited_by',
        'audited_at',
    ];

    protected $casts = [
        'capture_lat' => 'decimal:7',
        'capture_lng' => 'decimal:7',
        'gps_accuracy_meters' => 'decimal:2',
        'captured_at' => 'datetime',
        'audited_at' => 'datetime',
    ];

    public static array $SLOT_DEFINITIONS = [
        1 => 'School Facade & DepEd Signage',
        2 => 'Vehicle Arrival & Cargo Unloading',
        3 => 'Equipment Staging & Physical Count inside Custodian Room',
        4 => 'Signed Physical IAR Document with School Property Custodian',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function delivery()
    {
        return $this->belongsTo(Delivery::class);
    }

    public function auditor()
    {
        return $this->belongsTo(User::class, 'audited_by');
    }
}
