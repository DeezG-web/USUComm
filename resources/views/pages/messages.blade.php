@extends('layouts.app')
@section('title','Pesan')
@section('content')
<div class="welcome-head"><div><span class="eyebrow">KEEP IN TOUCH</span><h1>Pesan</h1><p class="sub">Semua percakapanmu, dalam satu tempat.</p></div></div>
<div class="chat-layout">
    <aside class="chat-list"><input class="chat-search" type="search" aria-label="Cari percakapan" placeholder="Cari percakapan"><div class="chat-empty">Belum ada percakapan yang dapat dicari.</div></aside>
    <section class="chat-main"><span>▤</span><h2>Belum ada percakapan.</h2><p>Mulai terhubung dengan mahasiswa lain untuk membuka chat.</p><a class="primary" href="/matching">Mulai ngobrol →</a></section>
</div>
@endsection