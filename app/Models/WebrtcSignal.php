<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebrtcSignal extends Model
{
    protected $fillable = [
        'call_session_id',
        'sender_id',
        'receiver_id',
        'signal_type',
        'payload',
        'consumed_at',
    ];

    protected function casts(): array
    {
        return [
            'consumed_at' => 'datetime',
        ];
    }

    public function callSession()
    {
        return $this->belongsTo(CallSession::class);
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }
}
