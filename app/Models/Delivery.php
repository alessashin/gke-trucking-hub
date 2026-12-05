<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'shipment_id',
        'school_id',
        'stop_order',
        'cargo_description',
        'total_packages',
        'total_weight_kg',
        'delivery_status', // 'Pending', 'In-Transit', 'Delivered', 'Inspection Pending', 'Completed'
        'arrived_at',
        'delivered_at',
        'recipient_name',
        'recipient_designation',
        'notes',
    ];

    protected $casts = [
        'arrived_at' => 'datetime',
        'delivered_at' => 'datetime',
        'total_weight_kg' => 'decimal:2',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    public function school()
    {
        return $this->belongsTo(School::class);
    }

    public function podPhotos()
    {
        return $this->hasMany(PodPhoto::class)->orderBy('slot_number');
    }

    public function signature()
    {
        return $this->hasOne(Signature::class);
    }

    public function iarDocument()
    {
        return $this->hasOne(IarDocument::class);
    }

    public function isPodComplete(): bool
    {
        return $this->podPhotos()->where('audit_status', 'Approved')->count() === 4;
    }
}
