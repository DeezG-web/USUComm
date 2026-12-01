<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BanAppeal extends Model
{
    protected $fillable = [
        'restriction_id',
        'user_id',
        'message',
        'evidence_path',
        'status',
        'reviewed_by',
        'review_note',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function restriction()
    {
        return $this->belongsTo(UserRestriction::class, 'restriction_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
