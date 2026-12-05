<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role', // 'Admin', 'Dispatcher', 'Warehouse Supervisor', 'Driver'
        'project_id',
        'allowed_projects',
        'phone',
        'license_no',
        'status', // 'Active', 'Inactive', 'On-Trip'
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function assignedShipments()
    {
        return $this->hasMany(Shipment::class, 'driver_id');
    }

    public function dispatchedShipments()
    {
        return $this->hasMany(Shipment::class, 'dispatcher_id');
    }

    public function auditedPhotos()
    {
        return $this->hasMany(PodPhoto::class, 'audited_by');
    }

    public function isDriver(): bool
    {
        return $this->role === 'Driver';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'Admin';
    }

    public function isDispatcher(): bool
    {
        return $this->role === 'Dispatcher';
    }

    public function isWarehouseSupervisor(): bool
    {
        return $this->role === 'Warehouse Supervisor';
    }
}
