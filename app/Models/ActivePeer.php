<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivePeer extends Model
{
    public const STATUS_AVAILABLE = 'available';
    public const STATUS_BUSY = 'busy';

    protected $table = 'active_peers';

    protected $fillable = [
        'user_id',
        'peer_id',
        'status',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOnline(Builder $query): Builder
    {
        return $query->where('updated_at', '>=', now()->subMinute());
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_AVAILABLE);
    }
}
