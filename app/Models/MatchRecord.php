<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchRecord extends Model
{
    protected $table = 'matches';

    protected $fillable = [
        'user_id',
        'matched_user_id',
        'room_code',
        'mode',
        'status',
        'started_at',
        'ended_at',
        'ended_by',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function matchedUser()
    {
        return $this->belongsTo(User::class, 'matched_user_id');
    }

    public function endedBy()
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    public function messages()
    {
        return $this->hasMany(Message::class, 'match_id');
    }

    public function callSessions()
    {
        return $this->hasMany(CallSession::class, 'match_id');
    }
}
