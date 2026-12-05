<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'client_name',
        'contract_no',
        'cargo_type',
        'lot_schema',
        'regions_json',
        'description',
        'status',
    ];

    protected $casts = [
        'lot_schema' => 'array',
        'regions_json' => 'array',
    ];

    public function schools()
    {
        return $this->hasMany(School::class);
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class);
    }

    public function deliveries()
    {
        return $this->hasMany(Delivery::class);
    }

    public function podPhotos()
    {
        return $this->hasMany(PodPhoto::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }
}
