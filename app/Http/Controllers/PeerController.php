<?php

namespace App\Http\Controllers;

use App\Models\ActivePeer;
use App\Models\SavedPeer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PeerController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'peer_id' => ['required', 'string', 'max:128'],
            'status' => ['nullable', 'in:available,busy'],
        ]);

        $userId = Auth::id();
        $peerId = trim($validated['peer_id']);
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

        $userId = Auth::id();
        $peerId = isset($validated['peer_id']) ? trim($validated['peer_id']) : null;
        $status = $validated['status'] ?? null;

        $activePeer = ActivePeer::where('user_id', $userId)->first();

        if (! $activePeer) {
            if (! $peerId) {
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
            if ($peerId && $peerId !== $activePeer->peer_id) {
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

        $savedFriendIds = SavedPeer::where('user_id', $userId)
            ->pluck('friend_user_id')
            ->all();

        $savedLookup = array_flip($savedFriendIds);

        $onlinePeers = ActivePeer::with('user:id,name,email,nim,faculty,study_program')
            ->where('user_id', '!=', $userId)
            ->where('updated_at', '>=', $cutoff)
            ->orderByDesc('updated_at')
            ->get()
            ->filter(fn (ActivePeer $peer) => $peer->user !== null)
            ->map(function (ActivePeer $peer) use ($savedLookup) {
                return [
                    'user_id' => $peer->user_id,
                    'peer_id' => $peer->peer_id,
                    'status' => $peer->status,
                    'name' => $peer->user->name,
                    'nim' => $peer->user->nim,
                    'faculty' => $peer->user->faculty,
                    'study_program' => $peer->user->study_program,
                    'is_saved' => isset($savedLookup[$peer->user_id]),
                    'updated_at' => $peer->updated_at?->toIso8601String(),
                ];
            })
            ->values();

        $savedPeers = SavedPeer::with([
            'friend:id,name,email,nim,faculty,study_program',
            'friend.activePeer',
        ])
            ->where('user_id', $userId)
            ->latest()
            ->get()
            ->filter(fn (SavedPeer $saved) => $saved->friend !== null)
            ->map(function (SavedPeer $saved) use ($cutoff) {
                $friend = $saved->friend;
                $active = $friend->activePeer;
                $isOnline = $active !== null
                    && $active->updated_at !== null
                    && $active->updated_at->gte($cutoff);

                return [
                    'user_id' => $friend->id,
                    'name' => $friend->name,
                    'email' => $friend->email,
                    'nim' => $friend->nim,
                    'faculty' => $friend->faculty,
                    'study_program' => $friend->study_program,
                    'is_online' => $isOnline,
                    'peer_id' => $isOnline ? $active->peer_id : null,
                    'status' => $isOnline ? $active->status : 'offline',
                    'is_saved' => true,
                ];
            })
            ->values();

        return response()->json([
            'ok' => true,
            'peers' => $onlinePeers,
            'saved_peers' => $savedPeers,
        ]);
    }

    public function addPeer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['nullable', 'string', 'max:255'],
            'peer_id' => ['nullable', 'string', 'max:128'],
            'username' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
        ]);

        $rawQuery = trim((string) (
            $validated['identifier']
            ?? $validated['peer_id']
            ?? $validated['email']
            ?? $validated['username']
            ?? ''
        ));

        if ($rawQuery === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Masukkan Peer ID, email, NIM, atau nama pengguna terlebih dahulu.',
            ], 422);
        }

        $targetUser = null;

        // 1. Cari berdasarkan peer_id di tabel active_peers
        $activePeer = ActivePeer::where('peer_id', $rawQuery)->first();
        if ($activePeer) {
            $targetUser = User::find($activePeer->user_id);
        }

        // 2. Jika tidak ditemukan sebagai peer_id, cari berdasarkan email, NIM, atau nama (username)
        if (! $targetUser) {
            $lowerQuery = mb_strtolower($rawQuery);
            $targetUser = User::query()
                ->whereRaw('LOWER(email) = ?', [$lowerQuery])
                ->orWhere('nim', $rawQuery)
                ->orWhereRaw('LOWER(name) = ?', [$lowerQuery])
                ->first();
        }

        if (! $targetUser) {
            return response()->json([
                'ok' => false,
                'message' => 'Peer atau pengguna tidak ditemukan. Pastikan Peer ID, email, NIM, atau nama sudah benar.',
            ], 404);
        }

        $userId = Auth::id();

        if ($targetUser->id === $userId) {
            return response()->json([
                'ok' => false,
                'message' => 'Kamu tidak bisa menambahkan dirimu sendiri sebagai peer.',
            ], 422);
        }

        $savedPeer = SavedPeer::firstOrCreate([
            'user_id' => $userId,
            'friend_user_id' => $targetUser->id,
        ]);

        $alreadySaved = ! $savedPeer->wasRecentlyCreated;
        $targetActive = $targetUser->activePeer;
        $isOnline = $targetActive !== null
            && $targetActive->updated_at !== null
            && $targetActive->updated_at->gte(now()->subMinute());

        return response()->json([
            'ok' => true,
            'already_saved' => $alreadySaved,
            'message' => $alreadySaved
                ? "{$targetUser->name} sudah ada di daftar peer tersimpan."
                : "{$targetUser->name} berhasil ditambahkan ke daftar peer tersimpan.",
            'friend' => [
                'user_id' => $targetUser->id,
                'name' => $targetUser->name,
                'nim' => $targetUser->nim,
                'faculty' => $targetUser->faculty,
                'is_online' => $isOnline,
                'peer_id' => $isOnline ? $targetActive->peer_id : null,
                'status' => $isOnline ? $targetActive->status : 'offline',
                'is_saved' => true,
            ],
        ], $alreadySaved ? 200 : 201);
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

        $isSaved = SavedPeer::where('user_id', $userId)
            ->where('friend_user_id', $candidate->user_id)
            ->exists();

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
                'is_saved' => $isSaved,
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
}
