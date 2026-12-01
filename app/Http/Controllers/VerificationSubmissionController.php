<?php

namespace App\Http\Controllers;

use App\Models\StudentVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VerificationSubmissionController extends Controller
{
    public function store(Request $request)
    {
        $user = $request->user();

        if ($user->verification_status === 'approved') {
            return back()->withErrors(['ktm_file' => 'Identitas mahasiswa Anda sudah terverifikasi.']);
        }

        $hasPendingWithDoc = $user->verification_status === 'pending'
            && $user->verifications()
                ->where('status', 'pending')
                ->whereNotNull('ktm_path')
                ->exists();

        if ($hasPendingWithDoc) {
            return back()->withErrors(['ktm_file' => 'Pengajuan verifikasi dengan dokumen Anda sedang ditinjau oleh admin.']);
        }

        $data = $request->validate([
            'document_type' => 'required|in:ktm,krs,surat_aktif',
            'ktm_file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:4096',
            'selfie_ktm_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'student_note' => 'nullable|string|max:500',
        ]);

        $ktmPath = $request->file('ktm_file')->store("verifications/{$user->id}", 'local');
        $selfiePath = $request->hasFile('selfie_ktm_file')
            ? $request->file('selfie_ktm_file')->store("verifications/{$user->id}", 'local')
            : null;

        DB::transaction(function () use ($user, $data, $ktmPath, $selfiePath) {
            // Perbarui entri pending awal (tanpa dokumen) atau buat pengajuan baru
            $existingDraft = $user->verifications()
                ->where('status', 'pending')
                ->whereNull('ktm_path')
                ->latest()
                ->first();

            $payload = [
                'document_type' => $data['document_type'],
                'ktm_path' => $ktmPath,
                'selfie_ktm_path' => $selfiePath,
                'student_note' => $data['student_note'] ?? null,
                'status' => 'pending',
                'revision_note' => null,
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
            ];

            if ($existingDraft) {
                $existingDraft->update($payload);
            } else {
                $user->verifications()->create($payload);
            }

            $user->update(['verification_status' => 'pending']);
        });

        return back()->with('success', 'Dokumen verifikasi berhasil diunggah dan menunggu tinjauan admin.');
    }

    public function document(Request $request, StudentVerification $verification, string $type)
    {
        abort_unless($verification->user_id === $request->user()->id, 403);
        abort_unless(in_array($type, ['ktm', 'selfie'], true), 404);

        $path = $type === 'ktm' ? $verification->ktm_path : $verification->selfie_ktm_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
