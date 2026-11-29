@extends('layouts.admin')
@section('title','Overview')
@section('content')
<div class="page-heading"><div><small>ADMIN OVERVIEW</small><h1>Good morning, {{ explode(' ',auth()->user()->name)[0] }}</h1><p>Ringkasan aktivitas USUComm hari ini.</p></div></div>
<div class="metric-grid">
    <a class="metric" href="{{ route('admin.users.index') }}"><span>Total Users</span><strong>{{ number_format($stats['users']) }}</strong><small>Mahasiswa terdaftar</small></a>
    <a class="metric" href="{{ route('admin.users.index',['account_status'=>'active']) }}"><span>Active Users</span><strong>{{ number_format($stats['active']) }}</strong><small>Akun aktif</small></a>
    <a class="metric" href="{{ route('admin.verification.index',['status'=>'pending']) }}"><span>Pending Verification</span><strong>{{ number_format($stats['pending']) }}</strong><small>Menunggu peninjauan</small></a>
    <a class="metric" href="{{ route('admin.reports.index') }}"><span>Open Reports</span><strong>{{ number_format($stats['reports']) }}</strong><small>Perlu ditangani</small></a>
    <a class="metric" href="{{ route('admin.statistics') }}"><span>Total Matches</span><strong>{{ number_format($stats['matches']) }}</strong><small>Pencocokan tercatat</small></a>
    <a class="metric" href="{{ route('admin.statistics') }}"><span>Total Messages</span><strong>{{ number_format($stats['messages']) }}</strong><small>Pesan tercatat</small></a>
</div>
<div class="dashboard-grid">
    <div class="panel"><div class="panel-title"><div><small>GROWTH</small><h2>User Growth</h2></div></div>
        @if($growth->count())<div class="bar-chart">@foreach($growth as $date=>$value)<div><i style="height:{{ max(12,$value*18) }}px"></i><span>{{ \Carbon\Carbon::parse($date)->format('d/m') }}</span></div>@endforeach</div>@else<div class="empty">Belum ada data pertumbuhan pengguna.</div>@endif
    </div>
    <div class="panel"><div class="panel-title"><div><small>ACTIVITY</small><h2>Daily Active Users</h2></div></div>
        @if($dailyActivity->count())<div class="bar-chart sage">@foreach($dailyActivity as $date=>$value)<div><i style="height:{{ max(12,$value*18) }}px"></i><span>{{ \Carbon\Carbon::parse($date)->format('d/m') }}</span></div>@endforeach</div>@else<div class="empty">Belum ada aktivitas harian tercatat.</div>@endif
    </div>
</div>
<div class="dashboard-grid lower">
    <div class="panel">
        <div class="panel-title"><div><small>VERIFICATION</small><h2>Verification Queue</h2></div><a href="{{ route('admin.verification.index') }}">View all →</a></div>
        @forelse($verificationQueue as $item)<div class="list-row"><span class="initial">{{ strtoupper(substr($item->user->name,0,1)) }}</span><div><strong>{{ $item->user->name }}</strong><small>{{ $item->user->nim }} · {{ $item->user->email }}</small></div><span class="badge pending">Pending</span></div>@empty<div class="empty">Tidak ada pengajuan menunggu.</div>@endforelse
    </div>
    <div class="panel">
        <div class="panel-title"><div><small>MODERATION</small><h2>Recent Reports</h2></div><a href="{{ route('admin.reports.index') }}">View all →</a></div>
        @forelse($recentReports as $report)<div class="list-row"><div><strong>#{{ str_pad($report->id,5,'0',STR_PAD_LEFT) }} · {{ $report->category }}</strong><small>{{ $report->reportedUser->name ?? '-' }}</small></div><span class="badge {{ str_replace('_','-',$report->status) }}">{{ str_replace('_',' ',ucfirst($report->status)) }}</span></div>@empty<div class="empty">Belum ada laporan.</div>@endforelse
    </div>
</div>
@endsection
