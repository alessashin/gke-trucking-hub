<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Signature extends Model
{
    use HasFactory;

    protected $fillable = [
        'delivery_id',
        'signer_name',
        'signer_title',
        'signature_path',
        'signed_at',
        'signature_lat',
        'signature_lng',
    ];

    protected $casts = [
        'signed_at' => 'datetime',
        'signature_lat' => 'decimal:7',
        'signature_lng' => 'decimal:7',
    ];

    public function delivery()
    {
        return $this->belongsTo(Delivery::class);
    }
}
