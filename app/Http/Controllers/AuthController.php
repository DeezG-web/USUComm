<?php

namespace App\Http\Controllers;

use App\Models\StudentVerification;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function loginForm()
    {
        return view('auth.login');
    }

    public function registerForm()
    {
        return view('auth.register');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (! Auth::attempt($data, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Email atau password belum tepat.'])->onlyInput('email');
        }

        $user = Auth::user();
        $user->syncExpiredRestrictions();

        if (in_array($user->account_status, ['suspended', 'banned'], true)) {
            $status = $user->account_status;
            $userId = $user->id;
            Auth::logout();
            $request->session()->put('appeal_user_id', $userId);

            return back()
                ->withErrors(['email' => "Akun Anda berstatus {$status}. Silakan ajukan banding jika merasa ini kekeliruan."])
                ->onlyInput('email');
        }

        $request->session()->regenerate();
        $request->session()->forget('appeal_user_id');

        $user->forceFill([
            'is_online' => true,
            'last_seen_at' => now(),
        ])->saveQuietly();

        if ($user->isAdmin()) {
            return redirect()->intended('/admin');
        }

        return redirect()->intended('/dashboard');
    }

    public function register(Request $request)
    {
        $minPassword = max(6, min(32, (int) SystemSetting::getValue('password_min_length', 8)));
        $manualVerification = SystemSetting::getBool('manual_verification', true);

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|unique:users',
            'nim' => 'required|string|max:30|unique:users',
            'faculty' => 'nullable|string|max:120',
            'study_program' => 'nullable|string|max:120',
            'entry_year' => 'nullable|integer|min:2000|max:2100',
            'password' => ['required', 'confirmed', Password::min($minPassword)],
        ]);

        $data['verification_status'] = $manualVerification ? 'pending' : 'approved';
        $data['verified_at'] = $manualVerification ? null : now();
        $data['account_status'] = 'active';
        $data['is_online'] = true;
        $data['last_seen_at'] = now();

        $user = User::create($data);

        StudentVerification::create([
            'user_id' => $user->id,
            'document_type' => 'ktm',
            'status' => $manualVerification ? 'pending' : 'approved',
            'submitted_at' => now(),
            'reviewed_at' => $manualVerification ? null : now(),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/dashboard');
    }

    public function logout(Request $request)
    {
        if ($user = $request->user()) {
            $user->forceFill(['is_online' => false])->saveQuietly();
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
