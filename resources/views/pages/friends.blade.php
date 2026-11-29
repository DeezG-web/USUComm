@extends('layouts.app')
@section('title','Teman')
@section('content')
<div class="welcome-head"><div><span class="eyebrow">YOUR CAMPUS CIRCLE</span><h1>Teman</h1><p class="sub">Kelola koneksi yang kamu bangun di USUComm.</p></div></div>
<div class="friends-layout">
    <section class="panel"><div class="friend-toolbar"><input type="search" aria-label="Cari teman" placeholder="Cari teman atau NIM"><select class="friend-filter" aria-label="Filter teman"><option>Semua teman</option><option>Online</option><option>Permintaan</option></select></div><div class="empty-state"><div class="empty-icon">♧</div><h2>Circle kamu dimulai dari sini.</h2><p>Belum ada teman yang tersimpan. Mulai dari Random Match untuk menemukan koneksi baru.</p><a class="primary" href="/matching">Temukan teman →</a></div></section>
    <aside class="panel"><div class="panel-head"><h3>Ringkasan</h3></div><div class="activity-list"><div class="activity-row"><span>♧</span><div><strong>0 Teman</strong><small>Belum ada koneksi</small></div></div><div class="activity-row"><span>●</span><div><strong>0 Online</strong><small>Belum ada aktivitas</small></div></div></div></aside>
</div>
@endsection