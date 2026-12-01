<?php

namespace App\Http\Controllers;

use App\Models\BanAppeal;
use App\Models\User;
use App\Models\UserRestriction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class BanAppealController extends Controller
{
    public function index(Request $request)
    {
        $appealUser = $this->resolveAppealUser($request);

        if ($appealUser) {
            $appealUser->syncExpiredRestrictions();
        }

        $restrictions = $appealUser
            ? $appealUser->restrictions()->with('admin')->latest()->get()
            : collect();

        $appeals = $appealUser
            ? BanAppeal::with('restriction')->where('user_id', $appealUser->id)->latest()->get()
            : collect();

        return view('pages.appeals', compact('appealUser', 'restrictions', 'appeals'));
    }

    public function verifyAccount(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return back()->withErrors(['email' => 'Email atau password tidak sesuai.'])->onlyInput('email');
        }

        $user->syncExpiredRestrictions();
        $request->session()->put('appeal_user_id', $user->id);

        return redirect()->route('appeals.index')->with('success', 'Akun terverifikasi. Silakan tinjau sanksi atau kirim pengajuan banding.');
    }

    public function store(Request $request)
    {
        $appealUser = $this->resolveAppealUser($request);
        abort_unless($appealUser, 403);

        $data = $request->validate([
            'restriction_id' => 'required|exists:user_restrictions,id',
            'message' => 'required|string|min:10|max:2000',
            'evidence' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:4096',
        ]);

        $restriction = UserRestriction::where('id', $data['restriction_id'])
            ->where('user_id', $appealUser->id)
            ->firstOrFail();

        if ($restriction->lifted_at !== null) {
            return back()->withErrors(['restriction_id' => 'Pembatasan pada sanksi ini sudah dicabut.']);
        }

        $hasPending = BanAppeal::where('restriction_id', $restriction->id)
            ->where('status', 'pending')
            ->exists();

        if ($hasPending) {
            return back()->withErrors(['restriction_id' => 'Anda sudah memiliki pengajuan banding yang sedang ditinjau untuk sanksi ini.']);
        }

        $evidencePath = $request->hasFile('evidence')
            ? $request->file('evidence')->store("appeals/{$appealUser->id}", 'local')
            : null;

        BanAppeal::create([
            'restriction_id' => $restriction->id,
            'user_id' => $appealUser->id,
            'message' => $data['message'],
            'evidence_path' => $evidencePath,
            'status' => 'pending',
        ]);

        return back()->with('success', 'Pengajuan banding berhasil dikirim dan menunggu peninjauan admin.');
    }

    private function resolveAppealUser(Request $request): ?User
    {
        if ($request->user()) {
            return $request->user();
        }

        $userId = $request->session()->get('appeal_user_id');

        return $userId ? User::find($userId) : null;
    }
}
