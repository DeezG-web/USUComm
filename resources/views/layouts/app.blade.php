<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#f7f8f3">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title','USUComm') · USUComm</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @auth
    @php
        $authUserPayload = [
            'id' => auth()->id(),
            'name' => auth()->user()->name,
            'nim' => auth()->user()->nim,
            'faculty' => auth()->user()->faculty ?? '',
        ];
    @endphp
    <script>window.AUTH_USER = @json($authUserPayload);</script>
    @endauth
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="appSidebar">
        <a class="brand" href="/dashboard" aria-label="USUComm dashboard"><span>u</span><strong>USU<em>Comm</em></strong></a>
        <nav class="side-nav" aria-label="Navigasi utama">
            <small>NAVIGASI</small>
            <a class="{{ request()->is('dashboard')?'active':'' }}" href="/dashboard"><b>⌂</b><span>Beranda</span></a>
            <a class="{{ request()->is('matching')?'active':'' }}" href="/matching"><b>✳</b><span>Random Match</span></a>
            <a class="{{ request()->is('messages')?'active':'' }}" href="/messages"><b>▤</b><span>Pesan</span></a>
            <a class="{{ request()->is('friends')?'active':'' }}" href="/friends"><b>♧</b><span>Teman</span></a>
        </nav>
        <nav class="side-nav" aria-label="Navigasi personal">
            <small>PERSONAL</small>
            <a class="{{ request()->is('profile')?'active':'' }}" href="/profile"><b>◉</b><span>Profil Saya</span></a>
            <a class="{{ request()->is('reports*')?'active':'' }}" href="{{ route('reports.index') }}"><b>⚑</b><span>Laporan</span></a>
            <a class="{{ request()->is('settings')?'active':'' }}" href="/settings"><b>⚙</b><span>Pengaturan</span></a>
        </nav>
        <div class="side-user">
            <span class="side-avatar" style="overflow:hidden">
                @if(auth()->user()->avatar)
                    <img src="{{ asset('storage/'.auth()->user()->avatar) }}" alt="{{ auth()->user()->name }}" style="width:100%;height:100%;object-fit:cover">
                @else
                    {{ strtoupper(substr(auth()->user()->name,0,1)) }}
                @endif
            </span>
            <div><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->nim }}</small></div>
            <form method="POST" action="/logout">@csrf<button aria-label="Keluar">↗</button></form>
        </div>
    </aside>
    <main class="app-main">
        <header class="app-topbar">
            <button class="mobile-menu" type="button" aria-label="Buka navigasi" onclick="document.getElementById('appSidebar').classList.toggle('open')">☰</button>
            <span>USUComm <i>/</i> @yield('title')</span>
            <span class="campus-status"><i></i> Campus community</span>
        </header>
        <section class="app-content">
            @if(session('success'))<div class="app-alert success">{{ session('success') }}</div>@endif
            @if($errors->any())<div class="app-alert error" role="alert">{{ $errors->first() }}</div>@endif
            @yield('content')
        </section>
    </main>
</div>
<script>document.addEventListener('click',function(e){if(window.innerWidth<760&&e.target.closest('.app-content')&&!e.target.closest('.mobile-menu'))document.getElementById('appSidebar').classList.remove('open')});</script>
</body>
</html>
