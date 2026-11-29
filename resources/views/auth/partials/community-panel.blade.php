<a class="auth-brand" href="{{ route('login') }}" aria-label="USUComm beranda">
    <span class="auth-brand-mark" aria-hidden="true">u</span>
    <span>USU<span class="auth-brand-accent">Comm</span></span>
</a>

<div class="auth-aside-copy">
    <span class="auth-step">{{ $step }}</span>
    <h2>{{ $headline }}</h2>
    <p>{{ $description }}</p>
</div>

<div class="auth-orbit" aria-hidden="true">
    <span class="auth-orbit-ring"></span>
    <span class="auth-orbit-dot"></span>
    <span class="auth-orbit-spark auth-orbit-spark-one">✦</span>
    <span class="auth-orbit-spark auth-orbit-spark-two">✧</span>
</div>

<div class="auth-aside-bottom">
    <h3>Komunitas untuk mahasiswa USU.</h3>
    <ul>
        @foreach ($benefits as $benefit)
            <li>{{ $benefit }}</li>
        @endforeach
    </ul>
    <span class="auth-campus">Universitas Sumatera Utara</span>
</div>
