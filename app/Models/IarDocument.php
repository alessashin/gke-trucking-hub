<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IarDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'delivery_id',
        'iar_number',
        'physical_barcode',
        'status', // 'Signed at School', 'In-Transit', 'Received at Warehouse', 'Submitted to DepEd'
        'current_holder_name',
        'current_location',
        'school_signed_date',
        'warehouse_received_date',
        'deped_submitted_date',
        'scanned_copy_path',
        'remarks',
    ];

    protected $casts = [
        'school_signed_date' => 'datetime',
        'warehouse_received_date' => 'datetime',
        'deped_submitted_date' => 'datetime',
    ];

    public function delivery()
    {
        return $this->belongsTo(Delivery::class);
    }

    public function custodyLogs()
    {
        return $this->hasMany(IarCustodyLog::class)->orderBy('handoff_time', 'desc');
    }
}
