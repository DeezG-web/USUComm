@extends('layouts.guest')

@section('title', 'Daftar')

@section('aside')
    @include('auth.partials.community-panel', [
        'step' => '01 / BUAT AKUN',
        'headline' => 'Temukan teman satu kampus.',
        'description' => 'Satu kampus, banyak cerita dan koneksi baru.',
        'benefits' => [
            'Terhubung dengan mahasiswa USU',
            'Temukan teman di luar circle-mu',
            'Ngobrol, berbagi, dan berkembang',
        ],
    ])
@endsection

@section('content')
    <div class="auth-heading">
        <span class="auth-pill">GABUNG KOMUNITAS</span>
        <h1 id="auth-title">Buat akunmu</h1>
        <p>Isi data berikut untuk mulai terhubung di USUComm.</p>
    </div>

    <form class="auth-form auth-form-register" method="POST" action="{{ route('register') }}">
        @csrf

        <label for="name">Nama lengkap</label>
        <input
            id="name"
            name="name"
            type="text"
            value="{{ old('name') }}"
            placeholder="Masukkan nama lengkap"
            autocomplete="name"
            maxlength="100"
            required
            autofocus
        >

        <div class="auth-field-row">
            <div>
                <label for="email">Email</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    placeholder="nama@usu.ac.id"
                    autocomplete="email"
                    required
                >
            </div>
            <div>
                <label for="nim">NIM</label>
                <input
                    id="nim"
                    name="nim"
                    type="text"
                    value="{{ old('nim') }}"
                    placeholder="Nomor induk mahasiswa"
                    autocomplete="off"
                    maxlength="30"
                    required
                >
            </div>
        </div>

        <div class="auth-field-row">
            <div>
                <label for="faculty">Fakultas <span class="auth-optional">Opsional</span></label>
                <input
                    id="faculty"
                    name="faculty"
                    type="text"
                    value="{{ old('faculty') }}"
                    placeholder="Fakultas"
                    autocomplete="organization"
                    maxlength="120"
                >
            </div>
            <div>
                <label for="study_program">Program studi <span class="auth-optional">Opsional</span></label>
                <input
                    id="study_program"
                    name="study_program"
                    type="text"
                    value="{{ old('study_program') }}"
                    placeholder="Program studi"
                    maxlength="120"
                >
            </div>
        </div>

        <label for="entry_year">Tahun masuk <span class="auth-optional">Opsional</span></label>
        <input
            id="entry_year"
            name="entry_year"
            type="number"
            value="{{ old('entry_year') }}"
            placeholder="Contoh: 2024"
            min="2000"
            max="2100"
            inputmode="numeric"
        >

        <div class="auth-field-row">
            <div>
                <label for="password">Password</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    placeholder="Minimal 8 karakter"
                    autocomplete="new-password"
                    required
                >
            </div>
            <div>
                <label for="password_confirmation">Konfirmasi password</label>
                <input
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    placeholder="Ulangi password"
                    autocomplete="new-password"
                    required
                >
            </div>
        </div>

        @if ($errors->any())
            <div class="auth-errors" role="alert">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <button class="auth-submit" type="submit">
            Buat akun
            <span aria-hidden="true">→</span>
        </button>
        <p class="auth-privacy">Data akunmu digunakan untuk membuat profil komunitas USU.</p>
    </form>

    <p class="auth-switch">
        Sudah punya akun?
        <a href="{{ route('login') }}">Masuk</a>
    </p>
@endsection
