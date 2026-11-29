@extends('layouts.admin')
@section('title','User Management')
@section('content')
<div class="page-heading"><div><small>ADMINISTRATION</small><h1>User Management</h1><p>Kelola akun mahasiswa terdaftar.</p></div></div>
<form class="filter-bar" method="GET">
    <input type="search" name="search" value="{{ request('search') }}" placeholder="Cari nama, NIM, atau email">
    <select name="faculty"><option value="">Semua fakultas</option>@foreach($faculties as $faculty)<option {{ request('faculty')==$faculty?'selected':'' }}>{{ $faculty }}</option>@endforeach</select>
    <select name="study_program"><option value="">Semua prodi</option>@foreach($programs as $program)<option {{ request('study_program')==$program?'selected':'' }}>{{ $program }}</option>@endforeach</select>
    <select name="entry_year"><option value="">Semua angkatan</option>@foreach($years as $year)<option {{ request('entry_year')==$year?'selected':'' }}>{{ $year }}</option>@endforeach</select>
    <select name="account_status"><option value="">Status akun</option>@foreach(['active','suspended','banned'] as $status)<option value="{{ $status }}" {{ request('account_status')==$status?'selected':'' }}>{{ ucfirst($status) }}</option>@endforeach</select>
    <select name="verification_status"><option value="">Verifikasi</option>@foreach(['pending','approved','rejected','need_revision'] as $status)<option value="{{ $status }}" {{ request('verification_status')==$status?'selected':'' }}>{{ str_replace('_',' ',ucfirst($status)) }}</option>@endforeach</select>
    <button class="btn primary" type="submit">Filter</button>
</form>
<div class="panel table-panel">
    <div class="table-wrap"><table><thead><tr><th>Pengguna</th><th>NIM</th><th>Fakultas / Prodi</th><th>Verifikasi</th><th>Status</th><th>Registrasi</th><th></th></tr></thead><tbody>
    @forelse($users as $user)<tr><td><div class="person"><span class="initial">{{ strtoupper(substr($user->name,0,1)) }}</span><div><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></div></div></td><td>{{ $user->nim }}</td><td>{{ $user->faculty ?: '-' }}<small>{{ $user->study_program ?: '-' }}</small></td><td><span class="badge {{ str_replace('_','-', $user->verification_status) }}">{{ str_replace('_',' ',ucfirst($user->verification_status)) }}</span></td><td><span class="badge {{ $user->account_status }}">{{ ucfirst($user->account_status) }}</span></td><td>{{ $user->created_at->format('d M Y') }}</td><td><a class="icon-link" href="{{ route('admin.users.show',$user) }}" title="Lihat detail">→</a></td></tr>@empty<tr><td colspan="7"><div class="empty">Tidak ada pengguna yang cocok.</div></td></tr>@endforelse
    </tbody></table></div>
    {{ $users->links() }}
</div>
@endsection
