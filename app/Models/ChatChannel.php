<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChatChannel extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'type', // 'all_coordinators', 'region_gc', 'direct'
        'region',
        'name',
        'dm_key',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function messages()
    {
        return $this->hasMany(ChatMessage::class, 'channel_id');
    }
}
