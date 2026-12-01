@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')

@section('title', 'Banding Sanksi')

@section('aside')
    @include('auth.partials.community-panel', [
        'step' => 'ACCOUNT APPEAL',
        'headline' => 'Ajukan peninjauan sanksi akun.',
        'description' => 'Jika akunmu dibatasi atau diblokir, jelaskan situasinya dan lampirkan bukti pendukung.',
        'benefits' => [
            'Transparansi riwayat sanksi akun',
            'Peninjauan langsung oleh tim moderator',
            'Pemulihan otomatis jika banding disetujui',
        ],
    ])
@endsection

@section('content')
    @if(!auth()->check())
        <div class="auth-heading">
            <span class="auth-pill">BAN APPEAL</span>
            <h1 id="auth-title">Banding Pembatasan Akun</h1>
            <p>Verifikasi akunmu untuk melihat sanksi aktif dan mengirim permohonan banding.</p>
        </div>

        @if(session('success'))
            <div class="auth-errors" style="background:#eaf3eb;color:#52796f;border-color:#c6dccb">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="auth-errors" role="alert">{{ $errors->first() }}</div>
        @endif
    @else
        <div class="welcome-head">
            <div>
                <span class="eyebrow">ACCOUNT APPEAL</span>
                <h1>Banding Pembatasan Akun</h1>
                <p class="sub">Tinjau riwayat pembatasan akun dan kirim pengajuan banding jika diperlukan.</p>
            </div>
            <a class="outline-btn" href="{{ route('reports.index') }}">← Kembali ke Laporan</a>
        </div>
    @endif

    @if(!$appealUser)
        <form class="auth-form" method="POST" action="{{ route('appeals.verify') }}">
            @csrf
            <label for="email">Email Akun</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="nama@usu.ac.id" required autofocus>
            <label for="password">Password</label>
            <input id="password" name="password" type="password" placeholder="Masukkan password" required>
            <button class="auth-submit" type="submit">Cek Status &amp; Ajukan Banding <span aria-hidden="true">→</span></button>
        </form>
        <p class="auth-switch"><a href="{{ route('login') }}">← Kembali ke halaman masuk</a></p>
    @else
        <div class="{{ auth()->check() ? 'panel' : '' }}" style="display:grid;gap:16px">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;border:1px solid var(--border);border-radius:12px;background:#f7f8f3">
                <div>
                    <strong style="display:block;font-size:13px">{{ $appealUser->name }} ({{ $appealUser->nim }})</strong>
                    <small style="color:var(--body)">Status akun: <strong>{{ strtoupper($appealUser->account_status) }}</strong></small>
                </div>
                @if(!auth()->check())
                    <a href="{{ route('login') }}" style="font-size:11px;font-weight:700;color:var(--primary)">Login →</a>
                @endif
            </div>

            @php
                $activeRestrictions = $restrictions->whereNull('lifted_at');
            @endphp

            @if($activeRestrictions->count())
                <form class="auth-form profile-form" method="POST" action="{{ route('appeals.store') }}" enctype="multipart/form-data">
                    @csrf
                    <label>Pilih sanksi yang ingin diajukan banding
                        <select name="restriction_id" style="height:42px;border:1px solid var(--border);border-radius:9px;background:#fbfcf8;color:var(--heading);padding:0 11px" required>
                            @foreach($activeRestrictions as $restriction)
                                <option value="{{ $restriction->id }}">
                                    {{ strtoupper(str_replace('_',' ',$restriction->type)) }} — {{ $restriction->reason }}
                                    @if($restriction->expires_at) (s.d. {{ $restriction->expires_at->format('d M Y H:i') }}) @endif
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label>Alasan pengajuan banding
                        <textarea name="message" minlength="10" maxlength="2000" required placeholder="Jelaskan alasan atau klarifikasi Anda..." style="min-height:96px;border:1px solid var(--border);border-radius:9px;background:#fbfcf8;padding:10px 11px">{{ old('message') }}</textarea>
                    </label>
                    <label>Bukti pendukung (Opsional, JPG/PNG/PDF, maks 4MB)
                        <input type="file" name="evidence" accept=".jpg,.jpeg,.png,.webp,.pdf" style="padding:8px">
                    </label>
                    <button class="{{ auth()->check() ? 'primary' : 'auth-submit' }}" type="submit">Kirim Pengajuan Banding</button>
                </form>
            @else
                <p style="margin:0;color:var(--body);font-size:12px">Tidak ada sanksi aktif pada akun ini.</p>
            @endif

            @if($appeals->count())
                <div style="border-top:1px solid var(--border);padding-top:14px">
                    <h3 style="margin:0 0 10px;font-size:13px">Riwayat Banding</h3>
                    <div style="display:grid;gap:10px">
                        @foreach($appeals as $appeal)
                            <div style="padding:12px;border:1px solid var(--border);border-radius:10px;background:#fbfcf8">
                                <div style="display:flex;justify-content:space-between;gap:8px">
                                    <strong style="font-size:12px">{{ ucfirst(str_replace('_',' ',$appeal->restriction->type ?? 'Sanksi')) }}</strong>
                                    <span style="font-size:10px;font-weight:800;color:var(--primary)">{{ strtoupper($appeal->status) }}</span>
                                </div>
                                <p style="margin:6px 0 0;font-size:11px;color:var(--body)">{{ $appeal->message }}</p>
                                @if($appeal->review_note)
                                    <small style="display:block;margin-top:6px;color:var(--primary)">Catatan admin: {{ $appeal->review_note }}</small>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif
@endsection
