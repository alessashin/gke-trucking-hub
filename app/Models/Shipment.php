<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'tracking_number',
        'batch_number',
        'driver_id',
        'dispatcher_id',
        'vehicle_plate',
        'vehicle_type',
        'origin_hub',
        'status', // 'Pending', 'Loading', 'In-Transit', 'Delayed', 'Completed'
        'dispatch_date',
        'estimated_completion',
        'remarks',
    ];

    protected $casts = [
        'dispatch_date' => 'date',
        'estimated_completion' => 'date',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function dispatcher()
    {
        return $this->belongsTo(User::class, 'dispatcher_id');
    }

    public function deliveries()
    {
        return $this->hasMany(Delivery::class)->orderBy('stop_order');
    }

    public function getProgressPercentageAttribute(): int
    {
        $total = $this->deliveries()->count();
        if ($total === 0) return 0;
        $completed = $this->deliveries()->where('delivery_status', 'Completed')->count();
        return (int) round(($completed / $total) * 100);
    }
}
