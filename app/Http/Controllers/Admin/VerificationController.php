<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StudentVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VerificationController extends Controller
{
    public function index(Request $request)
    {
        $items = StudentVerification::with('user')
            ->when($request->search, function ($q, $s) {
                $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%$s%")
                    ->orWhere('nim', 'like', "%$s%")
                    ->orWhere('email', 'like', "%$s%"));
            })
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $history = StudentVerification::with(['user', 'reviewer'])
            ->whereNot('status', 'pending')
            ->latest()
            ->take(10)
            ->get();

        return view('admin.verification.index', compact('items', 'history'));
    }

    public function approve(Request $request, StudentVerification $verification)
    {
        DB::transaction(function () use ($request, $verification) {
            $verification->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'revision_note' => null,
            ]);
            $verification->user->update([
                'verification_status' => 'approved',
                'verified_at' => now(),
                'account_status' => 'active',
            ]);
            AuditLog::create([
                'admin_id' => $request->user()->id,
                'action' => 'Approved student verification',
                'subject_type' => StudentVerification::class,
                'subject_id' => $verification->id,
                'ip_address' => $request->ip(),
            ]);
        });

        return back()->with('success', 'Verifikasi mahasiswa telah disetujui.');
    }

    public function reject(Request $request, StudentVerification $verification)
    {
        $request->validate([
            'revision_note' => 'nullable|string|max:1000',
            'status' => 'required|in:rejected,need_revision',
        ]);

        DB::transaction(function () use ($request, $verification) {
            $verification->update([
                'status' => $request->status,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'revision_note' => $request->revision_note,
            ]);
            $verification->user->update([
                'verification_status' => $request->status,
                'account_status' => 'active',
            ]);
            AuditLog::create([
                'admin_id' => $request->user()->id,
                'action' => 'Rejected or requested revision',
                'subject_type' => StudentVerification::class,
                'subject_id' => $verification->id,
                'changes' => ['status' => $request->status, 'note' => $request->revision_note],
                'ip_address' => $request->ip(),
            ]);
        });

        return back()->with('success', 'Keputusan verifikasi berhasil disimpan.');
    }

    public function document(StudentVerification $verification, string $type)
    {
        abort_unless(in_array($type, ['ktm', 'selfie'], true), 404);

        $path = $type === 'ktm' ? $verification->ktm_path : $verification->selfie_ktm_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
