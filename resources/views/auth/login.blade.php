@extends('layouts.guest')

@section('title', 'Masuk')

@section('aside')
    @include('auth.partials.community-panel', [
        'step' => 'WELCOME BACK',
        'headline' => 'Senang melihatmu kembali.',
        'description' => 'Percakapan kampusmu menunggumu.',
        'benefits' => [
            'Lanjutkan obrolan yang tertunda',
            'Kenalan baru lewat Random Match',
            'Tetap terhubung dengan teman kampus',
        ],
    ])
@endsection

@section('content')
    <div class="auth-heading">
        <span class="auth-pill">SELAMAT DATANG KEMBALI</span>
        <h1 id="auth-title">Masuk ke USUComm</h1>
        <p>Gunakan akunmu untuk terhubung dengan komunitas USU.</p>
    </div>

    <form class="auth-form" method="POST" action="{{ route('login') }}">
        @csrf

        <label for="email">Email USU</label>
        <input
            id="email"
            name="email"
            type="email"
            value="{{ old('email') }}"
            placeholder="nama@usu.ac.id"
            autocomplete="email"
            required
            autofocus
        >

        <label for="password">Password</label>
        <input
            id="password"
            name="password"
            type="password"
            placeholder="Masukkan password"
            autocomplete="current-password"
            required
        >

        @if ($errors->any())
            <div class="auth-errors" role="alert">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="auth-form-options">
            <label class="auth-checkbox" for="remember">
                <input id="remember" name="remember" type="checkbox" value="1" @checked(old('remember'))>
                <span>Ingat saya</span>
            </label>
        </div>

        <button class="auth-submit" type="submit">
            Masuk
            <span aria-hidden="true">→</span>
        </button>
    </form>

    <p class="auth-switch">
        Belum punya akun?
        <a href="{{ route('register') }}">Daftar sekarang</a>
    </p>
    <p class="auth-switch" style="margin-top:6px">
        Akun dibatasi atau diblokir?
        <a href="{{ route('appeals.index') }}">Ajukan banding</a>
    </p>
    <p class="auth-note">Ruang aman untuk mahasiswa Universitas Sumatera Utara.</p>
@endsection
