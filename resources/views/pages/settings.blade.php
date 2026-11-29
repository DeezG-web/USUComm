@extends('layouts.app')
@section('title','Pengaturan')
@section('content')
<div class="welcome-head"><div><span class="eyebrow">MAKE IT YOURS</span><h1>Pengaturan</h1><p class="sub">Atur kenyamanan, privasi, dan keamanan akunmu.</p></div></div>
<div class="settings-layout">
    <nav class="panel settings-tabs" aria-label="Kategori pengaturan">
        <button class="active" type="button" data-settings-tab="privacy">Privasi</button>
        <button type="button" data-settings-tab="account">Akun</button>
        <button type="button" data-settings-tab="notifications">Notifikasi</button>
        <button type="button" data-settings-tab="security">Keamanan</button>
    </nav>
    <section class="panel settings-section" data-settings-panel="privacy">
        <h2>Pengaturan Privasi & Notifikasi</h2><p>Pilih informasi yang ditampilkan dan notifikasi yang ingin kamu terima.</p>
        <form class="settings-form" action="{{ route('settings.update') }}" method="POST">@csrf
            <label><div>Tampilkan nama pada Random Match<small>Nama profilmu akan terlihat oleh pasangan pencocokan.</small></div><input type="checkbox" name="show_name_in_match" value="1" {{ ($preferences->show_name_in_match ?? 1)?'checked':'' }}></label>
            <label><div>Tampilkan NIM<small>NIM tetap disembunyikan secara default.</small></div><input type="checkbox" name="show_nim_in_match" value="1" {{ ($preferences->show_nim_in_match ?? 0)?'checked':'' }}></label>
            <label><div>Izinkan permintaan teman<small>Pengguna lain dapat mengirim permintaan pertemanan.</small></div><input type="checkbox" name="allow_friend_requests" value="1" {{ ($preferences->allow_friend_requests ?? 1)?'checked':'' }}></label>
            <label><div>Notifikasi pesan<small>Tampilkan notifikasi untuk pesan baru.</small></div><input type="checkbox" name="message_notifications" value="1" {{ ($preferences->message_notifications ?? 1)?'checked':'' }}></label>
            <div style="display:flex;justify-content:flex-end;margin-top:8px"><button class="primary" type="submit">Simpan Perubahan</button></div>
        </form>
    </section>
    <section class="panel settings-section" data-settings-panel="account" hidden><h2>Informasi Akun</h2><p>Kelola identitas utama yang digunakan pada profil USUComm.</p><div class="profile-details"><div><small>Email</small><strong>{{ auth()->user()->email }}</strong></div><div><small>NIM</small><strong>{{ auth()->user()->nim }}</strong></div><div><small>Status verifikasi</small><strong>{{ ucfirst(str_replace('_',' ',auth()->user()->verification_status)) }}</strong></div><div><small>Bergabung</small><strong>{{ auth()->user()->created_at->format('d M Y') }}</strong></div></div></section>
    <section class="panel settings-section" data-settings-panel="notifications" hidden><h2>Notifikasi</h2><p>Preferensi pesan dan aktivitas platform tersedia pada tab Privasi.</p><a class="secondary-btn" href="#" onclick="document.querySelector('[data-settings-tab=privacy]').click();return false">Atur notifikasi</a></section>
    <section class="panel settings-section" data-settings-panel="security" hidden><h2>Keamanan Akun</h2><p>Sesi aktif dapat dihentikan kapan saja. Gunakan password baru setelah login kembali.</p><form method="POST" action="/logout">@csrf<button class="danger-btn" type="submit">Keluar dari akun</button></form></section>
</div>
<script>
document.querySelectorAll('[data-settings-tab]').forEach(button=>button.addEventListener('click',()=>{
    document.querySelectorAll('[data-settings-tab]').forEach(item=>item.classList.remove('active'));
    document.querySelectorAll('[data-settings-panel]').forEach(panel=>panel.hidden=true);
    button.classList.add('active');
    const panel=document.querySelector('[data-settings-panel="'+button.dataset.settingsTab+'"]');
    if(panel)panel.hidden=false;
}));
</script>
@endsection