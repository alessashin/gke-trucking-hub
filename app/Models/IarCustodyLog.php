<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IarCustodyLog extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'iar_document_id',
        'transferred_by_user_id',
        'received_by_user_id',
        'stage', // 'School Handover', 'Transit Custody', 'Warehouse Check-in', 'DepEd Transmittal'
        'from_location',
        'to_location',
        'condition', // 'Pristine', 'Minor Crease', 'Damaged', 'Complete Wet-Ink'
        'handoff_time',
        'remarks',
    ];

    protected $casts = [
        'handoff_time' => 'datetime',
    ];

    public function iarDocument()
    {
        return $this->belongsTo(IarDocument::class);
    }

    public function transferredBy()
    {
        return $this->belongsTo(User::class, 'transferred_by_user_id');
    }

    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by_user_id');
    }
}
