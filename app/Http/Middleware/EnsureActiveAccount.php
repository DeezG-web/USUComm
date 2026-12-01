<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $user->syncExpiredRestrictions();

        if ($user->trashed() || in_array($user->account_status, ['suspended', 'banned'], true)) {
            $userId = $user->id;
            $status = $user->trashed() ? 'dihapus' : $user->account_status;

            $user->forceFill(['is_online' => false])->saveQuietly();
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put('appeal_user_id', $userId);

            return redirect()
                ->route('login')
                ->withErrors(['email' => "Akun Anda berstatus {$status}. Sesi Anda telah dihentikan."]);
        }

        // Perbarui status online dan last_seen_at maksimal setiap 1 menit
        if (! $user->is_online || ! $user->last_seen_at || $user->last_seen_at->lt(now()->subMinute())) {
            $user->forceFill([
                'is_online' => true,
                'last_seen_at' => now(),
            ])->saveQuietly();
        }

        return $next($request);
    }
}
