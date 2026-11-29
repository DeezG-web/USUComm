<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>@yield('title','Admin') - USUComm</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body>
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar">
        <a class="admin-brand" href="{{ route('admin.overview') }}"><span>u</span><strong>USU<em>Comm</em></strong></a>
        <nav>
            <small>ADMIN PANEL</small>
            <a class="{{ request()->routeIs('admin.overview')?'active':'' }}" href="{{ route('admin.overview') }}"><b>⌂</b>Overview</a>
            <a class="{{ request()->routeIs('admin.users.*')?'active':'' }}" href="{{ route('admin.users.index') }}"><b>♧</b>User Management</a>
            <a class="{{ request()->routeIs('admin.verification.*')?'active':'' }}" href="{{ route('admin.verification.index') }}"><b>✓</b>Student Verification</a>
            <a class="{{ request()->routeIs('admin.reports.*')?'active':'' }}" href="{{ route('admin.reports.index') }}"><b>⚑</b>Reports & Moderation</a>
            <a class="{{ request()->routeIs('admin.bans.*','admin.appeals.*')?'active':'' }}" href="{{ route('admin.bans.index') }}"><b>⊘</b>Ban Management</a>
            <a class="{{ request()->routeIs('admin.statistics')?'active':'' }}" href="{{ route('admin.statistics') }}"><b>▥</b>Activity Statistics</a>
            @if(auth()->user()->isSuperAdmin() || auth()->user()->canAdmin('settings'))
            <a class="{{ request()->routeIs('admin.settings.*')?'active':'' }}" href="{{ route('admin.settings.edit') }}"><b>⚙</b>System Settings</a>
            @endif
        </nav>
        <div class="admin-user">
            <div class="avatar">{{ strtoupper(substr(auth()->user()->name,0,1)) }}</div>
            <div><strong>{{ auth()->user()->name }}</strong><span>{{ auth()->user()->email }}</span></div>
            <form method="POST" action="/logout">@csrf<button title="Logout">↗</button></form>
        </div>
    </aside>
    <main class="admin-main">
        <header class="admin-topbar">
            <button class="menu-toggle" type="button" onclick="document.getElementById('adminSidebar').classList.toggle('open')">☰</button>
            <span>USUComm <i>/</i> @yield('title','Admin')</span>
            <span class="online"><i></i> Admin console</span>
        </header>
        <section class="admin-content">
            @if(session('success'))<div class="alert success">{{ session('success') }}</div>@endif
            @if($errors->any())<div class="alert error"><strong>Periksa kembali input:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            @yield('content')
        </section>
    </main>
</div>
</body>
</html>
