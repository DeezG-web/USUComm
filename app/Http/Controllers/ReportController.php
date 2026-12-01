<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Models\ReportEvidence;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $targets = User::where('role', 'student')
            ->where('id', '!=', $request->user()->id)
            ->orderBy('name')
            ->get(['id', 'name', 'nim']);

        $reports = $request->user()
            ->reportsSent()
            ->with(['reportedUser', 'evidences'])
            ->latest()
            ->get();

        $prefillUserId = $request->integer('user_id') ?: null;
        $prefillMatchId = $request->integer('match_id') ?: null;
        $categories = SystemSetting::moderationCategories();

        return view('pages.reports', compact('targets', 'reports', 'prefillUserId', 'prefillMatchId', 'categories'));
    }

    public function store(Request $request)
    {
        $categories = SystemSetting::moderationCategories();

        $data = $request->validate([
            'reported_user_id' => 'required|exists:users,id',
            'category' => ['required', Rule::in($categories)],
            'priority' => 'nullable|in:low,medium,high,critical',
            'description' => 'required|string|min:10|max:2000',
            'match_id' => 'nullable|exists:matches,id',
            'message_id' => 'nullable|exists:messages,id',
            'evidences' => 'nullable|array|max:3',
            'evidences.*' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:4096',
        ]);

        if ((int) $data['reported_user_id'] === $request->user()->id) {
            return back()->withErrors(['reported_user_id' => 'Anda tidak dapat melaporkan akun sendiri.'])->withInput();
        }

        DB::transaction(function () use ($request, $data) {
            $report = Report::create([
                'reporter_id' => $request->user()->id,
                'reported_user_id' => $data['reported_user_id'],
                'match_id' => $data['match_id'] ?? null,
                'message_id' => $data['message_id'] ?? null,
                'category' => $data['category'],
                'description' => $data['description'],
                'priority' => $data['priority'] ?? 'medium',
                'status' => 'open',
            ]);

            if ($request->hasFile('evidences')) {
                foreach ($request->file('evidences') as $file) {
                    $path = $file->store("report-evidences/{$report->id}", 'local');
                    ReportEvidence::create([
                        'report_id' => $report->id,
                        'file_path' => $path,
                        'file_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getClientMimeType(),
                        'file_size' => $file->getSize(),
                    ]);
                }
            }
        });

        return back()->with('success', 'Laporan pelanggaran berhasil dikirim ke moderator.');
    }

    public function evidence(Request $request, ReportEvidence $evidence)
    {
        abort_unless($evidence->report->reporter_id === $request->user()->id, 403);
        abort_unless($evidence->file_path && Storage::disk('local')->exists($evidence->file_path), 404);

        return Storage::disk('local')->response($evidence->file_path);
    }
}
