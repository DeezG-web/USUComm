<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f6f7f2">
    <title>@yield('title', 'Akun') · USUComm</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
</head>
<body class="auth-page">
    <main class="auth-shell">
        <aside class="auth-aside">
            @yield('aside')
        </aside>
        <section class="auth-card" aria-labelledby="auth-title">
            @yield('content')
        </section>
    </main>
    <script>
    document.querySelectorAll('input[type="password"]').forEach(function(input){
        if(input.closest('.password-field'))return;
        const wrapper=document.createElement('div');
        wrapper.className='password-field';
        input.parentNode.insertBefore(wrapper,input);
        wrapper.appendChild(input);
        wrapper.insertAdjacentHTML('beforeend','<button class="password-toggle" type="button" aria-label="Tampilkan password" title="Tampilkan password">👁</button>');
        const button=wrapper.querySelector('.password-toggle');
        button.addEventListener('click',function(){
            const visible=input.type==='text';
            input.type=visible?'password':'text';
            button.textContent=visible?'👁':'◉';
            button.setAttribute('aria-label',visible?'Tampilkan password':'Sembunyikan password');
        });
    });
    </script>
</body>
</html>
