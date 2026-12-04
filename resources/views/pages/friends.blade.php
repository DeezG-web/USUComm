@extends('layouts.app')
@section('title','Teman')
@section('content')
<style>
    .fr-hidden{display:none!important}
    .fr-alert{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px;padding:12px 14px;border-radius:10px;font-size:12px;font-weight:600;border:1px solid rgba(82,121,111,.14)}
    .fr-alert.success{background:#eaf3eb;color:#3d6658}
    .fr-alert.error{background:#fbeae7;color:#984e43;border-color:#f2ccc5}
    .fr-alert.info{background:#edf2e9;color:var(--primary-dark)}
    .fr-alert button{border:0;background:none;color:inherit;font-size:16px;font-weight:800;cursor:pointer;padding:0 4px}

    .fr-main-col{display:grid;gap:18px;align-content:start;min-width:0}
    .fr-section-head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px}
    .fr-section-head h2{margin:4px 0 0;font-size:16px}
    .fr-badge{display:inline-flex;align-items:center;justify-content:center;min-width:24px;height:24px;padding:0 8px;border-radius:999px;background:#edf2e9;color:var(--primary);font-size:10px;font-weight:800}
    .fr-badge.alert{background:#fdf4e3;color:#8a5a18}

    .fr-list{display:grid;gap:10px}
    .fr-item{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;border:1px solid var(--border);border-radius:13px;background:#fbfcf8}
    .fr-person{display:flex;align-items:center;gap:11px;min-width:0}
    .fr-avatar{width:40px;height:40px;border-radius:12px;background:#edf2e9;color:var(--primary);display:grid;place-items:center;font-weight:800;font-size:14px;flex-shrink:0;position:relative}
    .fr-avatar-dot{position:absolute;right:-2px;bottom:-2px;width:11px;height:11px;border-radius:50%;border:2px solid #fff;background:#b9c2ba}
    .fr-avatar-dot.online{background:#529e6d}
    .fr-meta{min-width:0;display:grid;gap:3px}
    .fr-name-row{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
    .fr-name-row strong{font-size:12px;color:var(--heading)}
    .fr-sub{font-size:10px;color:var(--body);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

    .fr-status-pill{display:inline-flex;align-items:center;gap:5px;padding:2px 8px;border-radius:999px;font-size:9px;font-weight:800}
    .fr-status-pill.online{background:#eaf3eb;color:#3d6658}
    .fr-status-pill.offline{background:#eef1ea;color:var(--body)}
    .fr-status-pill.pending{background:#fdf4e3;color:#8a5a18}
    .fr-status-pill .dot{width:6px;height:6px;border-radius:50%;background:currentColor}

    .fr-actions{display:flex;align-items:center;gap:7px;flex-shrink:0;flex-wrap:wrap}
    .fr-actions button,.fr-actions a{min-height:34px;padding:0 12px;font-size:10px}
    .fr-empty{padding:24px 16px;border:1px dashed var(--border);border-radius:12px;text-align:center;color:var(--body);font-size:11px;line-height:1.7;background:#fafbf8}

    .fr-search-results{margin-top:12px}
    .fr-toolbar-right{display:flex;align-items:center;gap:8px}
    @media(max-width:640px){
        .fr-item{flex-direction:column;align-items:stretch}
        .fr-actions{justify-content:flex-end}
    }
</style>

<div id="p2p-friends-app"
     data-url-users-search="{{ route('p2p.users.search') }}"
     data-url-friend-request="{{ route('p2p.friend-request') }}"
     data-url-friends="{{ route('p2p.friends') }}"
     data-url-friend-respond="{{ route('p2p.friend-respond') }}"
     data-url-messages="{{ route('messages') }}">

    <div class="welcome-head">
        <div>
            <span class="eyebrow">YOUR CAMPUS CIRCLE</span>
            <h1>Teman</h1>
            <p class="sub">Cari mahasiswa USU berdasarkan NIM atau nama, verifikasi permintaan pertemanan, dan mulai chat langsung secara P2P.</p>
        </div>
    </div>

    <div id="friends-notification" class="fr-alert info fr-hidden" role="status" aria-live="polite">
        <span id="friends-notification-text"></span>
        <button type="button" id="friends-notification-close" aria-label="Tutup notifikasi">×</button>
    </div>

    <div class="friends-layout">
        <div class="fr-main-col">
            {{-- 1. Cari Teman --}}
            <section class="panel">
                <div class="fr-section-head">
                    <div>
                        <span class="eyebrow">TEMUKAN MAHASISWA USU</span>
                        <h2>Cari Teman</h2>
                    </div>
                </div>

                <form id="friends-search-form" class="friend-toolbar" style="margin-bottom:0">
                    <input type="search" id="friends-search-input" aria-label="Cari teman berdasarkan NIM atau nama" placeholder="Masukkan NIM atau nama mahasiswa..." autocomplete="off">
                    <button type="submit" class="primary" id="btn-friends-search">Cari</button>
                </form>

                <div id="friends-search-results" class="fr-search-results fr-hidden"></div>
            </section>

            {{-- 2. Permintaan Pertemanan --}}
            <section class="panel">
                <div class="fr-section-head">
                    <div>
                        <span class="eyebrow">VERIFIKASI KONEKSI</span>
                        <h2>Permintaan Pertemanan</h2>
                    </div>
                    <span class="fr-badge alert" id="incoming-requests-count">0</span>
                </div>

                <div id="incoming-requests-list" class="fr-list">
                    <div class="fr-empty">Memuat permintaan pertemanan...</div>
                </div>
            </section>

            {{-- 3. Daftar Teman (Accepted) --}}
            <section class="panel">
                <div class="fr-section-head">
                    <div>
                        <span class="eyebrow">TEMAN TERVERIFIKASI</span>
                        <h2>Daftar Teman</h2>
                    </div>
                    <div class="fr-toolbar-right">
                        <span class="fr-badge" id="accepted-friends-count">0</span>
                        <select class="friend-filter" id="friends-status-filter" aria-label="Filter status teman" style="height:34px;font-size:11px;width:120px">
                            <option value="all">Semua teman</option>
                            <option value="online">Online</option>
                            <option value="offline">Offline</option>
                        </select>
                        <button type="button" class="secondary-btn" id="btn-friends-refresh" style="min-height:34px;padding:0 11px;font-size:10px">↻</button>
                    </div>
                </div>

                <div id="accepted-friends-list" class="fr-list">
                    <div class="fr-empty">Memuat daftar teman...</div>
                </div>
            </section>
        </div>

        {{-- Sidebar Ringkasan --}}
        <aside class="panel" style="height:max-content">
            <div class="panel-head"><h3>Ringkasan</h3></div>
            <div class="activity-list">
                <div class="activity-row">
                    <span>♧</span>
                    <div>
                        <strong id="summary-friends-count">0 Teman</strong>
                        <small>Pertemanan terverifikasi</small>
                    </div>
                </div>
                <div class="activity-row">
                    <span>●</span>
                    <div>
                        <strong id="summary-online-count">0 Online</strong>
                        <small>Aktif di P2P dalam 1 menit terakhir</small>
                    </div>
                </div>
                <div class="activity-row">
                    <span>✦</span>
                    <div>
                        <strong id="summary-pending-count">0 Permintaan</strong>
                        <small>Menunggu verifikasi kamu</small>
                    </div>
                </div>
            </div>
            <div style="display:grid;gap:8px;margin-top:16px">
                <a class="primary" href="{{ route('messages') }}" style="width:100%">▤ Buka Pesan P2P</a>
                <a class="secondary-btn" href="{{ route('matching') }}" style="width:100%">✳ Mulai Random Match</a>
            </div>
        </aside>
    </div>
</div>

<script src="{{ asset('js/p2p-friends.js') }}"></script>
@endsection
