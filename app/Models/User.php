<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'nim',
        'faculty',
        'study_program',
        'entry_year',
        'password',
        'role',
        'permissions',
        'account_status',
        'verification_status',
        'email_verified_at',
        'verified_at',
        'is_online',
        'last_seen_at',
        'avatar',
        'bio',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'is_online' => 'boolean',
            'entry_year' => 'integer',
            'password' => 'hashed',
            'permissions' => 'array',
        ];
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['super_admin', 'admin', 'moderator'], true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function canAdmin(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($permission, $this->permissions ?? [], true);
    }

    /**
     * Lift expired temporary bans automatically and restore account status when no active ban remains.
     */
    public function syncExpiredRestrictions(): void
    {
        if ($this->account_status !== 'suspended') {
            return;
        }

        $expired = $this->restrictions()
            ->whereNull('lifted_at')
            ->where('type', 'temporary_ban')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['lifted_at' => now()]);

        if ($expired > 0) {
            $hasActiveBan = $this->restrictions()
                ->whereNull('lifted_at')
                ->whereIn('type', ['temporary_ban', 'permanent_ban'])
                ->exists();

            if (! $hasActiveBan) {
                $this->update(['account_status' => 'active']);
                $this->refresh();
            }
        }
    }

    public function verifications()
    {
        return $this->hasMany(StudentVerification::class);
    }

    public function restrictions()
    {
        return $this->hasMany(UserRestriction::class);
    }

    public function reportsSent()
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }

    public function reportsReceived()
    {
        return $this->hasMany(Report::class, 'reported_user_id');
    }

    public function matchQueue()
    {
        return $this->hasOne(MatchQueue::class);
    }

    public function matchesInitiated()
    {
        return $this->hasMany(MatchRecord::class, 'user_id');
    }

    public function matchesReceived()
    {
        return $this->hasMany(MatchRecord::class, 'matched_user_id');
    }

    public function sentMessages()
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function receivedMessages()
    {
        return $this->hasMany(Message::class, 'receiver_id');
    }

    public function sentFriendRequests()
    {
        return $this->hasMany(Friendship::class, 'requester_id');
    }

    public function receivedFriendRequests()
    {
        return $this->hasMany(Friendship::class, 'addressee_id');
    }

    public function outgoingCalls()
    {
        return $this->hasMany(CallSession::class, 'caller_id');
    }

    public function incomingCalls()
    {
        return $this->hasMany(CallSession::class, 'callee_id');
    }

    public function activityLogs()
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function activePeer()
    {
        return $this->hasOne(ActivePeer::class);
    }

    public function savedPeers()
    {
        return $this->hasMany(SavedPeer::class, 'user_id');
    }
}
