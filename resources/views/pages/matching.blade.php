@extends('layouts.app')
@section('title','Random Match')
@section('content')
<div class="welcome-head"><div><span class="eyebrow">MEET SOMEONE NEW</span><h1>Random Match</h1><p class="sub">Temukan koneksi spontan bersama mahasiswa USU lainnya.</p></div></div>
<div class="match-layout">
    <div class="panel match-panel">
        <span class="eyebrow">RANDOM CONNECTION</span>
        <div class="match-stage" id="matchStage">
            <div class="match-symbol" id="matchSymbol">✳</div>
            <h2 id="matchTitle">Siap bertemu seseorang?</h2>
            <p id="matchDescription">Pencarian akan aktif ketika layanan matching real-time terhubung. Kamu tetap dapat mengatur informasi profil yang tampil.</p>
            <button class="primary" id="matchButton" type="button">✳ Mulai pencarian</button>
            <small id="matchStatus">Kamu bisa membatalkan pencarian kapan saja.</small>
        </div>
    </div>
    <aside class="panel privacy-panel">
        <h3>Atur pengalamanmu</h3><p>Kontrol informasi yang terlihat saat menemukan pasangan baru.</p>
        <form method="POST" action="{{ route('settings.update') }}">@csrf
            <label class="toggle-row">Tampilkan nama <input type="checkbox" name="show_name_in_match" value="1" {{ ($preferences->show_name_in_match ?? 1)?'checked':'' }}></label>
            <label class="toggle-row">Tampilkan NIM <input type="checkbox" name="show_nim_in_match" value="1" {{ ($preferences->show_nim_in_match ?? 0)?'checked':'' }}></label>
            <input type="hidden" name="allow_friend_requests" value="{{ ($preferences->allow_friend_requests ?? 1)?'1':'0' }}">
            <input type="hidden" name="message_notifications" value="{{ ($preferences->message_notifications ?? 1)?'1':'0' }}">
            <button class="secondary-btn" style="width:100%;margin-top:10px" type="submit">Simpan privasi</button>
        </form>
        <p class="privacy-note">♧ Jaga privasi dan jangan bagikan informasi sensitif kepada orang yang baru dikenal.</p>
    </aside>
</div>
<script>
const button=document.getElementById('matchButton');
button?.addEventListener('click',()=>{
    button.disabled=true;button.innerText='Mencari mahasiswa...';
    document.getElementById('matchSymbol').innerText='⌛';
    document.getElementById('matchTitle').innerText='Sedang mencari koneksi';
    document.getElementById('matchDescription').innerText='Sistem sedang menyiapkan pencarian dengan mahasiswa USU yang tersedia.';
    document.getElementById('matchStatus').innerText='Matching real-time belum terhubung ke backend.';
    setTimeout(()=>{button.disabled=false;button.innerText='Coba lagi';document.getElementById('matchSymbol').innerText='↻';},1800);
});
</script>
@endsection