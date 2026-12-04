@extends('layouts.app')
@section('title','Profil Saya')
@section('content')
<div class="welcome-head"><div><span class="eyebrow">YOUR IDENTITY</span><h1>Profil Saya</h1><p class="sub">Kenalkan dirimu kepada komunitas USU dan lengkapi verifikasi mahasiswa.</p></div></div>
<div class="profile-layout">
    <div style="display:grid;gap:16px;align-content:start">
        <section class="panel profile-card">
            <div class="profile-cover"></div>
            <div class="profile-body">
                <div class="profile-avatar" style="overflow:hidden">
                    @if(auth()->user()->avatar)
                        <img src="{{ asset('storage/'.auth()->user()->avatar) }}" alt="{{ auth()->user()->name }}" style="width:100%;height:100%;object-fit:cover">
                    @else
                        {{ strtoupper(substr(auth()->user()->name,0,1)) }}
                    @endif
                </div>
                <div class="profile-name-row">
                    <h2>{{ auth()->user()->name }}</h2>
                    <span class="verified-tag">{{ auth()->user()->verification_status==='approved' ? '✓ Verified Student' : 'Verifikasi '.str_replace('_',' ',auth()->user()->verification_status) }}</span>
                </div>
                <p class="profile-bio">{{ auth()->user()->bio ?: 'Mahasiswa Universitas Sumatera Utara. Tambahkan bio singkat untuk membantu orang lain mengenalmu.' }}</p>
                <div class="profile-details">
                    <div><small>NIM</small><strong>{{ auth()->user()->nim }}</strong></div>
                    <div><small>Email</small><strong>{{ auth()->user()->email }}</strong></div>
                    <div><small>Fakultas</small><strong>{{ auth()->user()->faculty ?: 'Belum diisi' }}</strong></div>
                    <div><small>Program studi</small><strong>{{ auth()->user()->study_program ?: 'Belum diisi' }}</strong></div>
                    <div><small>Tahun masuk</small><strong>{{ auth()->user()->entry_year ?: 'Belum diisi' }}</strong></div>
                    <div><small>Status akun</small><strong>{{ ucfirst(auth()->user()->account_status) }}</strong></div>
                </div>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <div>
                    <span class="eyebrow">STUDENT VERIFICATION</span>
                    <h3 style="margin-top:4px">Verifikasi Identitas Mahasiswa (KTM)</h3>
                </div>
                <span class="verified-tag">{{ strtoupper(str_replace('_',' ',auth()->user()->verification_status)) }}</span>
            </div>

            @php
                $vStatus = auth()->user()->verification_status;
                $isRevisionOrRejected = in_array($vStatus, ['need_revision', 'rejected'], true);
                $isPendingReview = $vStatus === 'pending' && $latestVerification && $latestVerification->status === 'pending' && $latestVerification->ktm_path;
            @endphp

            @if($isRevisionOrRejected)
                <div class="app-alert error" style="margin-top:14px;margin-bottom:0">
                    <strong>{{ $vStatus === 'need_revision' ? 'Perlu Revisi Verifikasi:' : 'Pengajuan Verifikasi Ditolak:' }}</strong>
                    {{ $latestVerification?->revision_note ?: 'Silakan unggah ulang dokumen identitas mahasiswa yang jelas dan valid.' }}
                </div>
            @elseif($latestVerification?->revision_note)
                <div class="app-alert error" style="margin-top:14px;margin-bottom:0">
                    <strong>Catatan Admin:</strong> {{ $latestVerification->revision_note }}
                </div>
            @endif

            @if($latestVerification?->ktm_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($latestVerification->ktm_path))
                <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:14px">
                    <a class="secondary-btn" href="{{ route('verification.document', [$latestVerification, 'ktm']) }}" target="_blank">Lihat Dokumen ({{ strtoupper($latestVerification->document_type ?? 'KTM') }})</a>
                    @if($latestVerification->selfie_ktm_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($latestVerification->selfie_ktm_path))
                        <a class="outline-btn" href="{{ route('verification.document', [$latestVerification, 'selfie']) }}" target="_blank">Lihat Selfie KTM</a>
                    @endif
                </div>
            @endif

            @if($vStatus === 'approved')
                <p class="sub" style="margin-top:14px">Identitas mahasiswa Anda telah diverifikasi pada {{ auth()->user()->verified_at?->format('d M Y H:i') ?: '-' }}.</p>
            @elseif($isPendingReview)
                <p class="sub" style="margin-top:14px">Dokumen verifikasi Anda sudah diterima pada {{ $latestVerification->submitted_at?->format('d M Y H:i') ?: '-' }} dan sedang menunggu peninjauan admin.</p>
            @else
                <form class="profile-form" method="POST" action="{{ route('verification.submit') }}" enctype="multipart/form-data" style="margin-top:16px">
                    @csrf
                    <label>Jenis dokumen
                        <select name="document_type" style="height:42px;border:1px solid var(--border);border-radius:9px;background:#fbfcf8;color:var(--heading);padding:0 11px" required>
                            @foreach(['ktm' => 'Kartu Tanda Mahasiswa (KTM)', 'krs' => 'Kartu Rencana Studi (KRS)', 'surat_aktif' => 'Surat Keterangan Aktif Kuliah'] as $docKey => $docLabel)
                                <option value="{{ $docKey }}" @selected(old('document_type', $latestVerification?->document_type ?? 'ktm') === $docKey)>{{ $docLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="profile-form-grid">
                        <label>File KTM / Dokumen (JPG, PNG, PDF, maks 4MB)
                            <input type="file" name="ktm_file" accept=".jpg,.jpeg,.png,.webp,.pdf" required style="padding:8px">
                        </label>
                        <label>Selfie dengan KTM (Opsional, JPG/PNG, maks 4MB)
                            <input type="file" name="selfie_ktm_file" accept=".jpg,.jpeg,.png,.webp" style="padding:8px">
                        </label>
                    </div>
                    <label>Catatan untuk admin (Opsional)
                        <textarea name="student_note" maxlength="500" placeholder="Tambahkan catatan jika diperlukan...">{{ old('student_note') }}</textarea>
                    </label>
                    <button class="primary" type="submit">{{ $isRevisionOrRejected ? 'Kirim Ulang Dokumen Verifikasi' : 'Kirim Dokumen Verifikasi' }}</button>
                </form>
            @endif
        </section>
    </div>

    <aside class="panel" style="height:max-content">
        <div class="panel-head"><h3>Edit Profil</h3></div>
        <form class="profile-form" method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" style="margin-top:16px">
            @csrf
            @method('PATCH')
            <label>Foto Profil / Avatar (Opsional, maks 2MB)
                <input type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp" style="padding:8px">
            </label>
            <label>Nama lengkap
                <input name="name" value="{{ old('name',auth()->user()->name) }}" maxlength="100" required>
            </label>
            <label>NIM (digunakan sebagai Peer ID)
                <input name="nim" value="{{ old('nim',auth()->user()->nim) }}" maxlength="30" required>
            </label>
            <div class="profile-form-grid">
                <label>Fakultas
                    <input name="faculty" value="{{ old('faculty',auth()->user()->faculty) }}" maxlength="120">
                </label>
                <label>Program studi
                    <input name="study_program" value="{{ old('study_program',auth()->user()->study_program) }}" maxlength="120">
                </label>
            </div>
            <label>Tahun masuk
                <input type="number" name="entry_year" value="{{ old('entry_year',auth()->user()->entry_year) }}" min="2000" max="2100">
            </label>
            <label>Bio
                <textarea name="bio" maxlength="500">{{ old('bio',auth()->user()->bio) }}</textarea>
            </label>
            <button class="primary" type="submit">Simpan Perubahan</button>
        </form>
    </aside>
</div>
@endsection
