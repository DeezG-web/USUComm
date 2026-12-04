<?php

namespace App\Http\Controllers;

use App\Models\ActivePeer;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class PeerController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'peer_id' => ['nullable', 'string', 'max:128'],
            'status' => ['nullable', 'in:available,busy'],
        ]);

        $user = Auth::user();
        $userId = $user->id;
        $peerId = trim((string) ($validated['peer_id'] ?? $user->nim ?? ''));

        if ($peerId === '') {
            return response()->json([
                'ok' => false,
                'message' => 'NIM / Peer ID belum diatur pada profil akun Anda.',
            ], 422);
        }

        $status = $validated['status'] ?? ActivePeer::STATUS_AVAILABLE;

        $existingOwner = ActivePeer::where('peer_id', $peerId)
            ->where('user_id', '!=', $userId)
            ->first();

        if ($existingOwner) {
            if ($existingOwner->updated_at && $existingOwner->updated_at->lt(now()->subMinute())) {
                $existingOwner->delete();
            } else {
                return response()->json([
                    'ok' => false,
                    'message' => 'Peer ID sedang digunakan oleh pengguna lain.',
                ], 422);
            }
        }

        $activePeer = ActivePeer::updateOrCreate(
            ['user_id' => $userId],
            [
                'peer_id' => $peerId,
                'status' => $status,
            ]
        );

        $activePeer->forceFill(['updated_at' => now()])->save();

        return response()->json([
            'ok' => true,
            'peer' => [
                'id' => $activePeer->id,
                'user_id' => $activePeer->user_id,
                'peer_id' => $activePeer->peer_id,
                'status' => $activePeer->status,
                'updated_at' => $activePeer->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'peer_id' => ['nullable', 'string', 'max:128'],
            'status' => ['nullable', 'in:available,busy'],
        ]);

        $user = Auth::user();
        $userId = $user->id;
        $peerId = trim((string) ($validated['peer_id'] ?? $user->nim ?? ''));
        $status = $validated['status'] ?? null;

        $activePeer = ActivePeer::where('user_id', $userId)->first();

        if (! $activePeer) {
            if ($peerId === '') {
                return response()->json([
                    'ok' => false,
                    'message' => 'Peer aktif belum terdaftar.',
                ], 404);
            }

            $activePeer = ActivePeer::create([
                'user_id' => $userId,
                'peer_id' => $peerId,
                'status' => $status ?? ActivePeer::STATUS_AVAILABLE,
            ]);
        } else {
            if ($peerId !== '' && $peerId !== $activePeer->peer_id) {
                $inUseByOther = ActivePeer::where('peer_id', $peerId)
                    ->where('user_id', '!=', $userId)
                    ->exists();

                if (! $inUseByOther) {
                    $activePeer->peer_id = $peerId;
                }
            }

            if ($status !== null) {
                $activePeer->status = $status;
            }

            $activePeer->updated_at = now();
            $activePeer->save();
        }

        return response()->json([
            'ok' => true,
            'peer_id' => $activePeer->peer_id,
            'status' => $activePeer->status,
            'updated_at' => $activePeer->updated_at?->toIso8601String(),
        ]);
    }

    public function peers(): JsonResponse
    {
        $userId = Auth::id();
        $cutoff = now()->subMinute();

        $onlinePeerRows = ActivePeer::with('user:id,name,email,nim,faculty,study_program')
            ->where('user_id', '!=', $userId)
            ->where('updated_at', '>=', $cutoff)
            ->orderByDesc('updated_at')
            ->get()
            ->filter(fn (ActivePeer $peer) => $peer->user !== null)
            ->values();

        $onlineUserIds = $onlinePeerRows->pluck('user_id')->all();
        $relationships = $this->relationshipMapForUsers($userId, $onlineUserIds);

        $onlinePeers = $onlinePeerRows->map(function (ActivePeer $peer) use ($relationships) {
            $rel = $relationships[$peer->user_id] ?? ['status' => 'none', 'friendship_id' => null];

            return [
                'user_id' => $peer->user_id,
                'peer_id' => $peer->peer_id,
                'status' => $peer->status,
                'name' => $peer->user->name,
                'nim' => $peer->user->nim,
                'faculty' => $peer->user->faculty,
                'study_program' => $peer->user->study_program,
                'relationship_status' => $rel['status'],
                'friendship_id' => $rel['friendship_id'],
                'is_saved' => $rel['status'] === 'accepted',
                'updated_at' => $peer->updated_at?->toIso8601String(),
            ];
        })->values();

        $acceptedFriends = $this->getAcceptedFriendsList($userId, $cutoff);

        return response()->json([
            'ok' => true,
            'peers' => $onlinePeers,
            'saved_peers' => $acceptedFriends,
        ]);
    }

    public function addPeer(Request $request): JsonResponse
    {
        return $this->friendRequest($request);
    }

    public function searchUsers(Request $request): JsonResponse
    {
        $userId = Auth::id();
        $q = trim((string) $request->query('q', ''));
        $cutoff = now()->subMinute();

        if ($q === '') {
            return response()->json([
                'ok' => true,
                'users' => [],
            ]);
        }

        $lowerLike = '%' . mb_strtolower($q) . '%';

        $users = User::with('activePeer')
            ->where('id', '!=', $userId)
            ->where('account_status', 'active')
            ->where(function ($query) use ($lowerLike) {
                $query->whereRaw('LOWER(nim) LIKE ?', [$lowerLike])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$lowerLike]);
            })
            ->orderByRaw('CASE WHEN LOWER(nim) = ? THEN 0 ELSE 1 END', [mb_strtolower($q)])
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'name', 'nim', 'faculty', 'study_program']);

        $relationships = $this->relationshipMapForUsers($userId, $users->pluck('id')->all());

        $results = $users->map(function (User $user) use ($relationships, $cutoff) {
            $active = $user->activePeer;
            $isOnline = $active !== null
                && $active->updated_at !== null
                && $active->updated_at->gte($cutoff);
            $rel = $relationships[$user->id] ?? ['status' => 'none', 'friendship_id' => null];

            return [
                'id' => $user->id,
                'user_id' => $user->id,
                'name' => $user->name,
                'nim' => $user->nim,
                'faculty' => $user->faculty,
                'study_program' => $user->study_program,
                'is_online' => $isOnline,
                'peer_id' => $isOnline ? $active->peer_id : $user->nim,
                'relationship_status' => $rel['status'],
                'friendship_id' => $rel['friendship_id'],
            ];
        })->values();

        return response()->json([
            'ok' => true,
            'users' => $results,
        ]);
    }

    public function friendRequest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'nim' => ['nullable', 'string', 'max:64'],
            'peer_id' => ['nullable', 'string', 'max:128'],
            'identifier' => ['nullable', 'string', 'max:255'],
        ]);

        $targetUser = null;

        if (! empty($validated['user_id'])) {
            $targetUser = User::where('account_status', 'active')->find($validated['user_id']);
        }

        if (! $targetUser) {
            $rawLookup = trim((string) (
                $validated['nim']
                ?? $validated['peer_id']
                ?? $validated['identifier']
                ?? ''
            ));

            if ($rawLookup === '') {
                return response()->json([
                    'ok' => false,
                    'message' => 'Masukkan NIM, nama, atau ID pengguna tujuan terlebih dahulu.',
                ], 422);
            }

            $lowerLookup = mb_strtolower($rawLookup);

            $targetUser = User::where('account_status', 'active')
                ->where(function ($query) use ($rawLookup, $lowerLookup) {
                    $query->where('nim', $rawLookup)
                        ->orWhereRaw('LOWER(email) = ?', [$lowerLookup])
                        ->orWhereRaw('LOWER(name) = ?', [$lowerLookup]);
                })
                ->first();

            if (! $targetUser) {
                $activePeer = ActivePeer::where('peer_id', $rawLookup)->first();
                if ($activePeer) {
                    $targetUser = User::where('account_status', 'active')->find($activePeer->user_id);
                }
            }
        }

        if (! $targetUser) {
            return response()->json([
                'ok' => false,
                'message' => 'Pengguna tidak ditemukan. Pastikan NIM atau nama sudah benar.',
            ], 404);
        }

        $userId = Auth::id();

        if ($targetUser->id === $userId) {
            return response()->json([
                'ok' => false,
                'message' => 'Kamu tidak bisa mengirim permintaan pertemanan ke dirimu sendiri.',
            ], 422);
        }

        $existing = Friendship::where(function ($q) use ($userId, $targetUser) {
            $q->where('sender_id', $userId)->where('receiver_id', $targetUser->id);
        })->orWhere(function ($q) use ($userId, $targetUser) {
            $q->where('sender_id', $targetUser->id)->where('receiver_id', $userId);
        })->first();

        if ($existing) {
            if ($existing->status === Friendship::STATUS_ACCEPTED) {
                return response()->json([
                    'ok' => true,
                    'status' => Friendship::STATUS_ACCEPTED,
                    'relationship_status' => 'accepted',
                    'friendship_id' => $existing->id,
                    'message' => "Kamu sudah berteman dengan {$targetUser->name}.",
                    'target' => $this->formatUserSummary($targetUser),
                ]);
            }

            if ($existing->status === Friendship::STATUS_PENDING) {
                if ($existing->sender_id === $userId) {
                    return response()->json([
                        'ok' => true,
                        'status' => Friendship::STATUS_PENDING,
                        'relationship_status' => 'pending_sent',
                        'friendship_id' => $existing->id,
                        'message' => "Permintaan pertemanan ke {$targetUser->name} sedang menunggu verifikasi.",
                        'target' => $this->formatUserSummary($targetUser),
                    ]);
                }

                // Target sebelumnya sudah mengirim permintaan kepada kita -> otomatis diterima
                $existing->update(['status' => Friendship::STATUS_ACCEPTED]);

                return response()->json([
                    'ok' => true,
                    'status' => Friendship::STATUS_ACCEPTED,
                    'relationship_status' => 'accepted',
                    'friendship_id' => $existing->id,
                    'message' => "Permintaan pertemanan dari {$targetUser->name} telah diverifikasi! Kalian sekarang berteman.",
                    'target' => $this->formatUserSummary($targetUser),
                ]);
            }

            // Status sebelumnya rejected -> hapus catatan lama agar bisa mengirim permintaan baru dengan arah terbaru
            $existing->delete();
        }

        $friendship = Friendship::create([
            'sender_id' => $userId,
            'receiver_id' => $targetUser->id,
            'status' => Friendship::STATUS_PENDING,
        ]);

        return response()->json([
            'ok' => true,
            'status' => Friendship::STATUS_PENDING,
            'relationship_status' => 'pending_sent',
            'friendship_id' => $friendship->id,
            'message' => "Permintaan pertemanan dikirim ke {$targetUser->name}. Menunggu verifikasi.",
            'target' => $this->formatUserSummary($targetUser),
        ], 201);
    }

    public function friends(): JsonResponse
    {
        $userId = Auth::id();
        $cutoff = now()->subMinute();

        $incomingRequests = Friendship::with([
            'sender:id,name,nim,faculty,study_program',
            'sender.activePeer',
        ])
            ->where('receiver_id', $userId)
            ->where('status', Friendship::STATUS_PENDING)
            ->latest()
            ->get()
            ->filter(fn (Friendship $row) => $row->sender !== null)
            ->map(function (Friendship $row) use ($cutoff) {
                $sender = $row->sender;
                $active = $sender->activePeer;
                $isOnline = $active !== null
                    && $active->updated_at !== null
                    && $active->updated_at->gte($cutoff);

                return [
                    'friendship_id' => $row->id,
                    'user_id' => $sender->id,
                    'name' => $sender->name,
                    'nim' => $sender->nim,
                    'faculty' => $sender->faculty,
                    'study_program' => $sender->study_program,
                    'is_online' => $isOnline,
                    'peer_id' => $isOnline ? $active->peer_id : $sender->nim,
                    'created_at' => $row->created_at?->toIso8601String(),
                ];
            })
            ->values();

        $sentRequests = Friendship::with('receiver:id,name,nim,faculty,study_program')
            ->where('sender_id', $userId)
            ->where('status', Friendship::STATUS_PENDING)
            ->latest()
            ->get()
            ->filter(fn (Friendship $row) => $row->receiver !== null)
            ->map(function (Friendship $row) {
                $receiver = $row->receiver;

                return [
                    'friendship_id' => $row->id,
                    'user_id' => $receiver->id,
                    'name' => $receiver->name,
                    'nim' => $receiver->nim,
                    'faculty' => $receiver->faculty,
                    'study_program' => $receiver->study_program,
                    'created_at' => $row->created_at?->toIso8601String(),
                ];
            })
            ->values();

        $acceptedFriends = $this->getAcceptedFriendsList($userId, $cutoff);
        $onlineFriendsCount = $acceptedFriends->where('is_online', true)->count();

        return response()->json([
            'ok' => true,
            'incoming_requests' => $incomingRequests,
            'sent_requests' => $sentRequests,
            'friends' => $acceptedFriends,
            'counts' => [
                'friends' => $acceptedFriends->count(),
                'online' => $onlineFriendsCount,
                'incoming_requests' => $incomingRequests->count(),
                'sent_requests' => $sentRequests->count(),
            ],
        ]);
    }

    public function friendRespond(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'friendship_id' => ['nullable', 'integer'],
            'sender_id' => ['nullable', 'integer'],
            'nim' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'in:accepted,rejected,accept,reject'],
            'action' => ['nullable', 'in:accepted,rejected,accept,reject'],
        ]);

        $rawAction = $validated['status'] ?? $validated['action'] ?? null;
        if (! $rawAction) {
            return response()->json([
                'ok' => false,
                'message' => 'Aksi respons tidak valid (gunakan accepted atau rejected).',
            ], 422);
        }

        $newStatus = match ($rawAction) {
            'accept', 'accepted' => Friendship::STATUS_ACCEPTED,
            'reject', 'rejected' => Friendship::STATUS_REJECTED,
        };

        $userId = Auth::id();
        $query = Friendship::with('sender:id,name,nim')
            ->where('receiver_id', $userId)
            ->where('status', Friendship::STATUS_PENDING);

        if (! empty($validated['friendship_id'])) {
            $query->where('id', $validated['friendship_id']);
        } elseif (! empty($validated['sender_id'])) {
            $query->where('sender_id', $validated['sender_id']);
        } elseif (! empty($validated['nim'])) {
            $sender = User::where('nim', trim($validated['nim']))->first();
            if (! $sender) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Pengirim permintaan pertemanan tidak ditemukan.',
                ], 404);
            }
            $query->where('sender_id', $sender->id);
        } else {
            return response()->json([
                'ok' => false,
                'message' => 'ID permintaan pertemanan wajib disertakan.',
            ], 422);
        }

        $friendship = $query->first();

        if (! $friendship) {
            return response()->json([
                'ok' => false,
                'message' => 'Permintaan pertemanan tidak ditemukan atau sudah diproses.',
            ], 404);
        }

        $friendship->update(['status' => $newStatus]);

        $senderName = $friendship->sender?->name ?? 'Mahasiswa USU';

        return response()->json([
            'ok' => true,
            'friendship_id' => $friendship->id,
            'status' => $newStatus,
            'relationship_status' => $newStatus === Friendship::STATUS_ACCEPTED ? 'accepted' : 'none',
            'message' => $newStatus === Friendship::STATUS_ACCEPTED
                ? "Permintaan pertemanan dari {$senderName} diterima!"
                : "Permintaan pertemanan dari {$senderName} ditolak.",
        ]);
    }

    public function randomMatch(Request $request): JsonResponse
    {
        $userId = Auth::id();
        $excludePeerId = trim((string) $request->query('exclude_peer_id', ''));

        $query = ActivePeer::with('user:id,name,nim,faculty,study_program')
            ->where('user_id', '!=', $userId)
            ->where('status', ActivePeer::STATUS_AVAILABLE)
            ->where('updated_at', '>=', now()->subMinute());

        if ($excludePeerId !== '') {
            $query->where('peer_id', '!=', $excludePeerId);
        }

        $candidate = $query->inRandomOrder()->first();

        if (! $candidate || ! $candidate->user) {
            return response()->json([
                'ok' => true,
                'matched' => false,
                'peer_id' => null,
                'peer' => null,
                'message' => 'Belum ada peer yang tersedia saat ini.',
            ]);
        }

        $rel = $this->relationshipMapForUsers($userId, [$candidate->user_id])[$candidate->user_id]
            ?? ['status' => 'none', 'friendship_id' => null];

        return response()->json([
            'ok' => true,
            'matched' => true,
            'peer_id' => $candidate->peer_id,
            'peer' => [
                'user_id' => $candidate->user_id,
                'peer_id' => $candidate->peer_id,
                'name' => $candidate->user->name,
                'nim' => $candidate->user->nim,
                'faculty' => $candidate->user->faculty,
                'study_program' => $candidate->user->study_program,
                'status' => $candidate->status,
                'relationship_status' => $rel['status'],
                'friendship_id' => $rel['friendship_id'],
                'is_saved' => $rel['status'] === 'accepted',
            ],
        ]);
    }

    public function remove(Request $request): JsonResponse
    {
        $userId = Auth::id();
        $peerId = trim((string) $request->input('peer_id', ''));

        $query = ActivePeer::where('user_id', $userId);

        if ($peerId !== '') {
            $query->where('peer_id', $peerId);
        }

        $deleted = $query->delete();

        return response()->json([
            'ok' => true,
            'deleted' => $deleted,
        ]);
    }

    /**
     * Build a map [otherUserId => ['status' => none|pending_sent|pending_received|accepted, 'friendship_id' => ?int]].
     */
    private function relationshipMapForUsers(int $userId, array $otherUserIds): array
    {
        $ids = array_values(array_unique(array_filter($otherUserIds)));
        if (empty($ids)) {
            return [];
        }

        $rows = Friendship::where(function ($q) use ($userId, $ids) {
            $q->where('sender_id', $userId)->whereIn('receiver_id', $ids);
        })->orWhere(function ($q) use ($userId, $ids) {
            $q->where('receiver_id', $userId)->whereIn('sender_id', $ids);
        })->get();

        $map = [];
        foreach ($rows as $row) {
            $otherId = $row->sender_id === $userId ? $row->receiver_id : $row->sender_id;

            if ($row->status === Friendship::STATUS_ACCEPTED) {
                $status = 'accepted';
            } elseif ($row->status === Friendship::STATUS_PENDING) {
                $status = $row->sender_id === $userId ? 'pending_sent' : 'pending_received';
            } else {
                $status = 'none';
            }

            // Prioritaskan status accepted/pending jika pernah ada data ganda
            if (! isset($map[$otherId]) || $status === 'accepted') {
                $map[$otherId] = [
                    'status' => $status,
                    'friendship_id' => $row->status === Friendship::STATUS_REJECTED ? null : $row->id,
                ];
            }
        }

        return $map;
    }

    private function getAcceptedFriendsList(int $userId, \Illuminate\Support\Carbon $cutoff): Collection
    {
        $rows = Friendship::with([
            'sender:id,name,email,nim,faculty,study_program',
            'sender.activePeer',
            'receiver:id,name,email,nim,faculty,study_program',
            'receiver.activePeer',
        ])
            ->where('status', Friendship::STATUS_ACCEPTED)
            ->where(function ($q) use ($userId) {
                $q->where('sender_id', $userId)->orWhere('receiver_id', $userId);
            })
            ->latest('updated_at')
            ->get();

        $seen = [];
        $friends = collect();

        foreach ($rows as $row) {
            $friend = $row->sender_id === $userId ? $row->receiver : $row->sender;
            if (! $friend || isset($seen[$friend->id])) {
                continue;
            }
            $seen[$friend->id] = true;

            $active = $friend->activePeer;
            $isOnline = $active !== null
                && $active->updated_at !== null
                && $active->updated_at->gte($cutoff);

            $friends->push([
                'friendship_id' => $row->id,
                'user_id' => $friend->id,
                'name' => $friend->name,
                'email' => $friend->email,
                'nim' => $friend->nim,
                'faculty' => $friend->faculty,
                'study_program' => $friend->study_program,
                'is_online' => $isOnline,
                'peer_id' => $isOnline ? $active->peer_id : $friend->nim,
                'status' => $isOnline ? $active->status : 'offline',
                'is_saved' => true,
                'relationship_status' => 'accepted',
            ]);
        }

        return $friends
            ->sortBy([
                ['is_online', 'desc'],
                ['name', 'asc'],
            ])
            ->values();
    }

    private function formatUserSummary(User $user): array
    {
        return [
            'id' => $user->id,
            'user_id' => $user->id,
            'name' => $user->name,
            'nim' => $user->nim,
            'faculty' => $user->faculty,
            'study_program' => $user->study_program,
        ];
    }
}
