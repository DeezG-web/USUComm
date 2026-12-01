<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchQueue extends Model
{
    protected $fillable = [
        'user_id',
        'mode',
        'preferred_faculty',
        'status',
        'joined_at',
        'matched_at',
    ];

    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
            'matched_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
