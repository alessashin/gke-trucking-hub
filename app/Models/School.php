<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class School extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'school_id', // DepEd official 6-digit ID
        'school_name',
        'region',
        'division',
        'municipality',
        'barangay',
        'complete_address',
        'latitude',
        'longitude',
        'contact_person',
        'contact_number',
        'lot_allocations',
        'assigned_lots_label',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'lot_allocations' => 'array',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function deliveries()
    {
        return $this->hasMany(Delivery::class);
    }

    public function getGoogleMapsNavigationUrlAttribute(): string
    {
        return "https://www.google.com/maps/dir/?api=1&destination={$this->latitude},{$this->longitude}";
    }
}
