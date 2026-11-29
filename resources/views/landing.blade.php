<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>USUComm - Connect Beyond Campus</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<nav class="landing-nav" aria-label="Navigasi utama">
    <a class="landing-brand" href="/"><span>u</span><strong>USU<em>Comm</em></strong></a>
    <div class="landing-links"><a href="#features">Fitur</a><a href="#how">Cara kerja</a><a href="{{ route('login') }}">Masuk</a><a class="primary" href="{{ route('register') }}">Get Started</a></div>
</nav>
<main>
    <section class="landing-hero">
        <div class="landing-copy"><span class="pill">KOMUNITAS MAHASISWA USU</span><h1>Connect <em>Beyond</em> Campus.</h1><p>Temukan orang baru, bangun koneksi yang bermakna, dan berkomunikasi dengan sesama mahasiswa Universitas Sumatera Utara dalam satu ruang yang aman.</p><div class="landing-actions"><a class="primary" href="{{ route('register') }}">Get Started →</a><a class="outline-btn" href="#features">Explore Features</a></div></div>
        <div class="landing-visual" aria-hidden="true"><div class="person-card one"><div class="portrait">●</div><strong>Mahasiswa USU</strong><small>Teman baru menunggumu</small></div><div class="person-card two"><div class="portrait">✦</div><strong>Mulai terhubung</strong><small>Chat · Match · Community</small></div></div>
    </section>
    <section class="landing-sections" id="features">
        <div class="feature-heading"><small>SEMUA TEMPAT TERHUBUNG</small><h2>Satu kampus, banyak kemungkinan.</h2><p>Fitur yang dirancang untuk mempertemukan mahasiswa dan membangun komunitas.</p></div>
        <div class="feature-grid">
            <article class="feature-card"><span>✳</span><h3>Random Matching</h3><p>Temukan mahasiswa lain secara spontan dan kembangkan lingkaran pertemananmu.</p></article>
            <article class="feature-card"><span>▤</span><h3>Real-Time Chat</h3><p>Mulai percakapan yang nyaman dengan pesan pribadi dan pengalaman chat modern.</p></article>
            <article class="feature-card"><span>◉</span><h3>Voice & Video Call</h3><p>Berbincang lebih dekat melalui panggilan suara dan video yang aman.</p></article>
            <article class="feature-card"><span>♧</span><h3>Friends & Connections</h3><p>Kelola pertemanan, permintaan, dan koneksi kampus dalam satu tempat.</p></article>
            <article class="feature-card"><span>✓</span><h3>Student Verification</h3><p>Identitas mahasiswa diperiksa melalui proses verifikasi yang terkontrol.</p></article>
            <article class="feature-card"><span>♢</span><h3>Community Safety</h3><p>Laporkan perilaku tidak pantas dan jaga privasi selama berinteraksi.</p></article>
        </div>
    </section>
    <section class="landing-sections" id="how"><div class="feature-heading"><small>CARA KERJA</small><h2>Mulai terhubung dalam empat langkah.</h2></div><div class="feature-grid"><article class="feature-card"><span>01</span><h3>Create Your Account</h3><p>Daftarkan diri menggunakan email dan identitas mahasiswa.</p></article><article class="feature-card"><span>02</span><h3>Verify Your Identity</h3><p>Lengkapi data NIM untuk proses verifikasi manual.</p></article><article class="feature-card"><span>03</span><h3>Meet New Students</h3><p>Gunakan Random Match untuk bertemu mahasiswa USU lainnya.</p></article></div></section>
</main>
<footer class="landing-footer"><div><strong>USUComm</strong><span>© {{ date('Y') }} · Universitas Sumatera Utara Community</span></div></footer>
</body>
</html>
