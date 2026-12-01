<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\ReportEvidence;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ModerationController extends Controller
{
    public function index(Request $request)
    {
        $reports = Report::with(['reporter', 'reportedUser', 'moderator', 'evidences'])
            ->when($request->search, function ($q, $s) {
                $q->where('id', $s)
                    ->orWhereHas('reporter', fn ($u) => $u->where('name', 'like', "%$s%"))
                    ->orWhereHas('reportedUser', fn ($u) => $u->where('name', 'like', "%$s%"));
            })
            ->when($request->category, fn ($q, $v) => $q->where('category', $v))
            ->when($request->priority, fn ($q, $v) => $q->where('priority', $v))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $categories = SystemSetting::moderationCategories();

        return view('admin.reports.index', compact('reports', 'categories'));
    }

    public function update(Request $request, Report $report)
    {
        $request->validate([
            'status' => 'required|in:open,under_review,resolved,dismissed',
            'moderator_note' => 'nullable|string|max:2000',
        ]);

        $before = $report->status;
        $report->update([
            'status' => $request->status,
            'moderator_id' => $request->user()->id,
            'moderator_note' => $request->moderator_note,
            'resolved_at' => in_array($request->status, ['resolved', 'dismissed'], true) ? now() : null,
        ]);

        AuditLog::create([
            'admin_id' => $request->user()->id,
            'action' => 'Updated report moderation status',
            'subject_type' => Report::class,
            'subject_id' => $report->id,
            'changes' => ['from' => $before, 'to' => $request->status, 'note' => $request->moderator_note],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Status laporan berhasil diperbarui.');
    }

    public function evidence(ReportEvidence $evidence)
    {
        abort_unless($evidence->file_path && Storage::disk('local')->exists($evidence->file_path), 404);

        return Storage::disk('local')->response($evidence->file_path);
    }
}
