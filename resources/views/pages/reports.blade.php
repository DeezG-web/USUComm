@extends('layouts.app')
@section('title','Laporan Pelanggaran')
@section('content')
<div class="welcome-head">
    <div>
        <span class="eyebrow">COMMUNITY SAFETY</span>
        <h1>Laporan Pelanggaran</h1>
        <p class="sub">Laporkan perilaku tidak pantas, spam, atau penyalahgunaan akun beserta bukti pendukung.</p>
    </div>
    <a class="outline-btn" href="{{ route('appeals.index') }}">Banding Sanksi →</a>
</div>

<div class="profile-layout">
    <section class="panel">
        <div class="panel-head">
            <h3>Riwayat Laporan Saya</h3>
            <small style="color:var(--body)">{{ $reports->count() }} laporan</small>
        </div>
        <div class="activity-list" style="margin-top:16px">
            @forelse($reports as $report)
                <div class="activity-row" style="grid-template-columns:1fr auto;align-items:start;padding:12px 0">
                    <div>
                        <strong>#{{ str_pad($report->id,5,'0',STR_PAD_LEFT) }} · {{ $report->category }} ({{ ucfirst($report->priority) }})</strong>
                        <small>Terlapor: {{ $report->reportedUser->name ?? '-' }} ({{ $report->reportedUser->nim ?? '-' }}) · {{ $report->created_at->format('d M Y H:i') }}</small>
                        <p style="margin:8px 0 0;font-size:11px;color:var(--body);line-height:1.6">{{ $report->description }}</p>
                        @if($report->evidences->count())
                            <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">
                                @foreach($report->evidences as $ev)
                                    <a class="secondary-btn" style="min-height:30px;padding:0 10px" href="{{ route('reports.evidence', $ev) }}" target="_blank">{{ $ev->file_name }}</a>
                                @endforeach
                            </div>
                        @endif
                        @if($report->moderator_note)
                            <small style="margin-top:8px;color:var(--primary)">Catatan moderator: {{ $report->moderator_note }}</small>
                        @endif
                    </div>
                    <span class="verified-tag">{{ strtoupper(str_replace('_',' ',$report->status)) }}</span>
                </div>
            @empty
                <div class="empty-state" style="min-height:180px">
                    <div class="empty-icon">⚑</div>
                    <h2>Belum ada laporan dikirim.</h2>
                    <p>Gunakan formulir di samping jika kamu menemukan pelanggaran komunitas.</p>
                </div>
            @endforelse
        </div>
    </section>

    <aside class="panel" style="height:max-content">
        <div class="panel-head"><h3>Buat Laporan Baru</h3></div>
        <form class="profile-form" method="POST" action="{{ route('reports.store') }}" enctype="multipart/form-data" style="margin-top:16px">
            @csrf
            @if($prefillMatchId)
                <input type="hidden" name="match_id" value="{{ $prefillMatchId }}">
            @endif
            <label>Pengguna yang dilaporkan
                <select name="reported_user_id" style="height:42px;border:1px solid var(--border);border-radius:9px;background:#fbfcf8;color:var(--heading);padding:0 11px" required>
                    <option value="">Pilih pengguna</option>
                    @foreach($targets as $target)
                        <option value="{{ $target->id }}" @selected(old('reported_user_id', $prefillUserId) == $target->id)>{{ $target->name }} · {{ $target->nim }}</option>
                    @endforeach
                </select>
            </label>
            <div class="profile-form-grid">
                <label>Kategori
                    <select name="category" style="height:42px;border:1px solid var(--border);border-radius:9px;background:#fbfcf8;color:var(--heading);padding:0 11px" required>
                        @foreach(['Harassment','Inappropriate Profile','Spam','Impersonation','Abusive Language','Other'] as $category)
                            <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Prioritas
                    <select name="priority" style="height:42px;border:1px solid var(--border);border-radius:9px;background:#fbfcf8;color:var(--heading);padding:0 11px">
                        @foreach(['low','medium','high','critical'] as $priority)
                            <option value="{{ $priority }}" @selected(old('priority', 'medium') === $priority)>{{ ucfirst($priority) }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label>Kronologi / Deskripsi Pelanggaran
                <textarea name="description" minlength="10" maxlength="2000" required placeholder="Jelaskan kronologi pelanggaran secara singkat dan jelas...">{{ old('description') }}</textarea>
            </label>
            <label>Lampiran Bukti (Opsional, maks 3 file JPG/PNG/PDF, 4MB/file)
                <input type="file" name="evidences[]" accept=".jpg,.jpeg,.png,.webp,.pdf" multiple style="padding:8px">
            </label>
            <button class="primary" type="submit">Kirim Laporan</button>
        </form>
    </aside>
</div>
@endsection
