@extends('layouts.app')
@section('title','Random Match')
@section('content')
<style>
    .p2p-hidden{display:none!important}
    .p2p-notification{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px;padding:12px 14px;border-radius:10px;font-size:12px;font-weight:600;border:1px solid rgba(82,121,111,.14);box-shadow:0 8px 20px rgba(38,61,53,.05)}
    .p2p-notification.info{background:#edf2e9;color:var(--primary-dark)}
    .p2p-notification.success{background:#eaf3eb;color:#3d6658}
    .p2p-notification.warning{background:#fdf4e3;color:#8a5a18;border-color:#efd9af}
    .p2p-notification.error{background:#fbeae7;color:#984e43;border-color:#f2ccc5}
    .p2p-notification-close{border:0;background:none;color:inherit;font-size:16px;font-weight:800;cursor:pointer;padding:0 4px;line-height:1}

    /* Lobby P2P extensions (uses existing theme variables) */
    .p2p-lobby-main{display:grid;gap:18px;min-width:0}
    .p2p-lobby-side{display:grid;gap:18px;align-content:start}
    .p2p-panel-top{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px}
    .p2p-status-pill{display:inline-flex;align-items:center;gap:6px;padding:6px 11px;border-radius:20px;background:#edf2e9;color:var(--primary);font-size:10px;font-weight:800}
    .p2p-status-pill .dot{width:7px;height:7px;border-radius:50%;background:#70a17f}
    .p2p-status-pill.connecting{background:#fdf4e3;color:#8a5a18}
    .p2p-status-pill.connecting .dot{background:#d4942a}
    .p2p-status-pill.offline{background:#fbeae7;color:#984e43}
    .p2p-status-pill.offline .dot{background:#c55c4b}

    .p2p-id-bar{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:11px 14px;border-radius:12px;background:#f7f8f3;border:1px solid var(--border);margin-bottom:14px}
    .p2p-id-meta{display:grid;gap:2px;min-width:0}
    .p2p-id-meta small{color:var(--body);font-size:10px;font-weight:700}
    .p2p-id-code{font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:12px;font-weight:700;color:var(--heading);word-break:break-all}
    .p2p-id-bar .secondary-btn{min-height:34px;padding:0 12px;font-size:10px}

    .p2p-peer-sections{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-top:14px}
    .p2p-peer-col-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;padding-bottom:8px;border-bottom:1px solid #eef1ea}
    .p2p-peer-col-head h4{margin:0;font-size:12px;font-weight:800;color:var(--heading)}
    .p2p-count-badge{padding:3px 8px;border-radius:999px;background:#edf2e9;color:var(--primary);font-size:10px;font-weight:800}
    .p2p-peer-list{display:grid;gap:9px;max-height:310px;overflow-y:auto;padding-right:2px}
    .p2p-peer-item{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:11px 12px;border:1px solid var(--border);border-radius:12px;background:#fbfcf8}
    .p2p-peer-info{min-width:0;display:grid;gap:3px}
    .p2p-peer-name{font-size:12px;font-weight:800;color:var(--heading);display:flex;align-items:center;gap:6px;flex-wrap:wrap}
    .p2p-peer-sub{font-size:10px;color:var(--body);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .p2p-peer-actions{display:flex;align-items:center;gap:6px;flex-shrink:0}
    .p2p-peer-actions button{min-height:32px;padding:0 10px;font-size:10px}
    .p2p-tag{display:inline-flex;align-items:center;gap:4px;padding:2px 7px;border-radius:999px;font-size:9px;font-weight:800}
    .p2p-tag.available{background:#eaf3eb;color:#3d6658}
    .p2p-tag.busy{background:#fdf4e3;color:#8a5a18}
    .p2p-tag.offline{background:#eef1ea;color:var(--body)}
    .p2p-tag.saved{background:#edf2e9;color:var(--primary)}
    .p2p-empty-list{padding:22px 14px;border:1px dashed var(--border);border-radius:12px;text-align:center;color:var(--body);font-size:11px;line-height:1.6;background:#fafbf8}

    .p2p-add-form{display:grid;gap:10px;margin-top:12px}
    .p2p-add-form input{width:100%;height:42px;border:1px solid var(--border);border-radius:9px;background:#fbfcf8;color:var(--heading);padding:0 12px;outline:none;font-size:12px}
    .p2p-add-form input:focus{border-color:#78978d;box-shadow:0 0 0 3px rgba(82,121,111,.10)}
    .p2p-form-feedback{font-size:11px;font-weight:600;line-height:1.5;margin:0}
    .p2p-form-feedback.success{color:#3d6658}
    .p2p-form-feedback.error{color:#984e43}

    /* Searching State */
    .p2p-searching-panel{max-width:680px;margin:20px auto 0;padding:34px 28px;text-align:center;border-radius:18px}
    .p2p-pulse-wrap{position:relative;width:104px;height:104px;margin:12px auto 18px;display:grid;place-items:center}
    .p2p-pulse-wrap .match-symbol{margin-bottom:0;position:relative;z-index:2}
    .p2p-pulse-ring{position:absolute;inset:0;border-radius:30px;border:2px solid var(--primary);opacity:0;animation:p2pPulse 2s cubic-bezier(.22,.61,.36,1) infinite}
    .p2p-pulse-ring.delay{animation-delay:.9s}
    @keyframes p2pPulse{0%{transform:scale(.92);opacity:.72}100%{transform:scale(1.48);opacity:0}}
    .p2p-searching-panel h2{margin:0 0 6px;font-size:20px;color:var(--heading)}
    .p2p-searching-panel p{margin:0 auto 18px;max-width:440px;color:var(--body);font-size:12px;line-height:1.6}
    .p2p-preview-box{position:relative;width:100%;max-width:420px;aspect-ratio:16/10;margin:0 auto 20px;border-radius:16px;overflow:hidden;background:#1e2d28;border:1px solid var(--border);box-shadow:0 14px 32px rgba(38,61,53,.12)}
    .p2p-preview-box video{width:100%;height:100%;object-fit:cover;display:block;transform:scaleX(-1)}
    .p2p-video-fallback{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;padding:18px;background:rgba(30,45,40,.92);color:#e6ebdd;text-align:center;font-size:12px;font-weight:600}
    .p2p-video-fallback span{font-size:26px}
    .p2p-video-label{position:absolute;left:10px;bottom:10px;z-index:3;padding:4px 9px;border-radius:999px;background:rgba(20,32,28,.74);color:#fff;font-size:10px;font-weight:700;backdrop-filter:blur(4px)}

    /* Connected State (2-column split-screen) */
    .p2p-connected-grid{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(300px,.85fr);gap:18px;margin-top:20px;align-items:stretch}
    .p2p-video-card{display:flex;flex-direction:column;gap:14px;border-radius:18px}
    .p2p-connected-head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
    .p2p-connected-peer{display:grid;gap:2px;min-width:0}
    .p2p-connected-peer h2{font-size:16px;margin:0;color:var(--heading)}
    .p2p-connected-peer small{font-size:11px;color:var(--body)}
    .p2p-connected-head-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
    .p2p-connected-head-actions .secondary-btn{min-height:34px;padding:0 12px;font-size:10px}

    .p2p-video-stage{position:relative;width:100%;aspect-ratio:16/10;min-height:320px;border-radius:16px;overflow:hidden;background:#192622;border:1px solid var(--border)}
    #remote-video{width:100%;height:100%;object-fit:cover;display:block;background:#192622}
    .p2p-local-pip{position:absolute;right:14px;bottom:14px;width:30%;min-width:136px;max-width:210px;aspect-ratio:16/10;border-radius:12px;overflow:hidden;background:#243831;border:2px solid rgba(255,255,255,.78);box-shadow:0 12px 28px rgba(0,0,0,.35);z-index:4}
    #local-video{width:100%;height:100%;object-fit:cover;display:block;transform:scaleX(-1)}
    .p2p-local-pip .p2p-video-fallback{font-size:10px;padding:8px}
    .p2p-local-pip .p2p-video-fallback span{font-size:18px}

    .p2p-controls-bar{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
    .p2p-controls-bar button{width:100%;padding:0 10px;font-size:11px}
    .p2p-controls-bar button.is-muted{background:#fbeae7;color:#984e43;border-color:#f2ccc5}
    .p2p-controls-bar button:disabled{opacity:.55;cursor:not-allowed}

    /* Chat Card */
    .p2p-chat-card{display:flex;flex-direction:column;height:560px;border-radius:18px;padding:0;overflow:hidden}
    .p2p-chat-header{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:16px 18px;border-bottom:1px solid var(--border);background:#fbfcf8}
    .p2p-chat-header h3{margin:0;font-size:14px}
    .p2p-chat-header small{font-size:10px;color:var(--primary);font-weight:700;background:#edf2e9;padding:4px 9px;border-radius:999px}
    .p2p-chat-box{flex:1;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:10px;background:#f7f8f3}
    .p2p-msg{max-width:84%;padding:10px 12px;border-radius:13px;font-size:12px;line-height:1.55;word-break:break-word;display:grid;gap:4px}
    .p2p-msg.me{align-self:flex-end;background:var(--primary);color:#fff;border-bottom-right-radius:4px}
    .p2p-msg.peer{align-self:flex-start;background:#fff;color:var(--heading);border:1px solid var(--border);border-bottom-left-radius:4px}
    .p2p-msg.system{align-self:center;max-width:95%;background:#edf2e9;color:var(--primary-dark);font-size:10px;font-weight:700;padding:6px 11px;border-radius:999px;text-align:center}
    .p2p-msg-meta{font-size:9px;opacity:.75;font-weight:700}
    .p2p-file-card{display:grid;gap:6px;padding:8px 10px;border-radius:9px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.22)}
    .p2p-msg.peer .p2p-file-card{background:#f7f8f3;border-color:var(--border)}
    .p2p-file-preview{max-width:220px;max-height:180px;border-radius:8px;object-fit:cover;display:block}
    .p2p-file-link{display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:800;text-decoration:underline;color:inherit}

    .p2p-selected-file{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 14px;background:#edf2e9;border-top:1px solid var(--border);font-size:11px;color:var(--primary-dark);font-weight:700}
    .p2p-selected-file button{border:0;background:none;color:var(--primary-dark);font-weight:800;cursor:pointer;font-size:14px}

    .p2p-chat-form{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:8px;padding:12px 14px;border-top:1px solid var(--border);background:#fff;align-items:center}
    .p2p-file-trigger{position:relative;min-height:42px;padding:0 12px;border-radius:10px;border:1px solid var(--border);background:#fbfcf8;color:var(--heading);display:inline-flex;align-items:center;justify-content:center;gap:6px;font-size:11px;font-weight:800;cursor:pointer;overflow:hidden}
    .p2p-file-trigger:hover{background:#edf2e9;color:var(--primary)}
    .p2p-file-trigger input[type="file"]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}
    .p2p-chat-form input[type="text"]{height:42px;width:100%;border:1px solid var(--border);border-radius:10px;background:#fbfcf8;color:var(--heading);padding:0 12px;font-size:12px;outline:none}
    .p2p-chat-form input[type="text"]:focus{border-color:#78978d;box-shadow:0 0 0 3px rgba(82,121,111,.10)}

    @media(max-width:1100px){
        .p2p-peer-sections{grid-template-columns:1fr}
        .p2p-connected-grid{grid-template-columns:1fr}
        .p2p-chat-card{height:460px}
    }
    @media(max-width:760px){
        .p2p-controls-bar{grid-template-columns:repeat(2,minmax(0,1fr))}
        .p2p-video-stage{min-height:240px}
        .p2p-local-pip{width:36%;min-width:112px;right:10px;bottom:10px}
        .p2p-searching-panel{padding:24px 16px}
    }
</style>

<div id="p2p-app"
     data-user-id="{{ auth()->id() }}"
     data-user-name="{{ auth()->user()->name }}"
     data-user-nim="{{ auth()->user()->nim }}"
     data-user-faculty="{{ auth()->user()->faculty ?? '' }}"
     data-show-name="{{ ($preferences->show_name_in_match ?? 1) ? '1' : '0' }}"
     data-show-nim="{{ ($preferences->show_nim_in_match ?? 0) ? '1' : '0' }}"
     data-url-register="{{ route('p2p.register') }}"
     data-url-heartbeat="{{ route('p2p.heartbeat') }}"
     data-url-peers="{{ route('p2p.peers') }}"
     data-url-add-peer="{{ route('p2p.add-peer') }}"
     data-url-random-match="{{ route('p2p.random-match') }}"
     data-url-remove="{{ route('p2p.remove') }}"
     data-url-users-search="{{ route('p2p.users.search') }}"
     data-url-friend-request="{{ route('p2p.friend-request') }}"
     data-url-friends="{{ route('p2p.friends') }}"
     data-url-friend-respond="{{ route('p2p.friend-respond') }}"
     data-url-messages="{{ route('messages') }}"
     data-ice-servers="{{ json_encode(config('webrtc.ice_servers', [])) }}">

    <div class="welcome-head">
        <div>
            <span class="eyebrow">MEET SOMEONE NEW</span>
            <h1>Random Match</h1>
            <p class="sub">Temukan koneksi spontan secara langsung (Peer-to-Peer) bersama mahasiswa USU lainnya.</p>
        </div>
    </div>

    {{-- Global P2P Notification Area --}}
    <div id="p2p-notification" class="p2p-notification info p2p-hidden" role="status" aria-live="polite">
        <span id="p2p-notification-text"></span>
        <button type="button" id="p2p-notification-close" class="p2p-notification-close" aria-label="Tutup notifikasi">×</button>
    </div>

    {{-- STATE 1: LOBBY STATE (Default tampil) --}}
    <div id="lobby-state">
        <div class="match-layout">
            <div class="p2p-lobby-main">
                <div class="panel match-panel">
                    <div class="p2p-panel-top">
                        <span class="eyebrow">RANDOM CONNECTION</span>
                        <span id="peer-connection-badge" class="p2p-status-pill connecting">
                            <span class="dot"></span>
                            <span id="peer-connection-label">Menghubungkan PeerJS...</span>
                        </span>
                    </div>

                    <div class="p2p-id-bar">
                        <div class="p2p-id-meta">
                            <small>Peer ID Kamu (NIM)</small>
                            <span id="my-peer-id" class="p2p-id-code">{{ auth()->user()->nim ?: 'NIM belum diatur' }}</span>
                        </div>
                        <button type="button" class="secondary-btn" id="btn-copy-peer-id" disabled>Salin NIM</button>
                    </div>

                    <div class="match-stage" id="matchStage">
                        <div class="match-symbol" id="matchSymbol">✳</div>
                        <h2 id="matchTitle">Siap bertemu seseorang?</h2>
                        <p id="matchDescription">Mulai koneksi Peer-to-Peer acak untuk video call, audio, chat teks, dan berbagi file langsung antar mahasiswa USU tanpa menyimpan riwayat chat di server.</p>
                        <button class="primary" id="btn-random-match" type="button" disabled>✳ Mulai Koneksi / Random Match</button>
                        <small id="matchStatus">Kamu bisa membatalkan pencarian kapan saja.</small>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-head">
                        <div>
                            <span class="eyebrow">DIREKTORI PEER AKTIF</span>
                            <h3 style="margin-top:4px">Daftar Peer Online &amp; Teman</h3>
                        </div>
                        <div style="display:flex;gap:8px;align-items:center">
                            <a href="{{ route('friends') }}" class="outline-btn" style="min-height:34px;padding:0 12px;font-size:10px">♧ Kelola Teman</a>
                            <button type="button" class="secondary-btn" id="btn-refresh-peers" style="min-height:34px;padding:0 12px;font-size:10px">↻ Muat Ulang</button>
                        </div>
                    </div>

                    <div class="p2p-peer-sections">
                        <div>
                            <div class="p2p-peer-col-head">
                                <h4>Peer Online</h4>
                                <span class="p2p-count-badge" id="online-peers-count">0</span>
                            </div>
                            <div id="online-peers-list" class="p2p-peer-list">
                                <div class="p2p-empty-list">Memuat daftar peer online...</div>
                            </div>
                        </div>

                        <div>
                            <div class="p2p-peer-col-head">
                                <h4>Teman Terverifikasi</h4>
                                <span class="p2p-count-badge" id="saved-peers-count">0</span>
                            </div>
                            <div id="saved-peers-list" class="p2p-peer-list">
                                <div class="p2p-empty-list">Memuat daftar teman...</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="p2p-lobby-side">
                <aside class="panel">
                    <h3>Tambah Teman (Verifikasi)</h3>
                    <p style="color:var(--body);font-size:10px;line-height:1.7;margin:6px 0 0">Kirim permintaan pertemanan menggunakan NIM atau nama mahasiswa. Setelah diterima, kamu dapat langsung chat di halaman Pesan.</p>
                    <form id="add-peer-form" class="p2p-add-form" novalidate>
                        <input type="text" id="add-peer-input" name="identifier" placeholder="Masukkan NIM atau nama lengkap" autocomplete="off" required>
                        <button class="primary" id="btn-add-peer" type="submit" style="width:100%">+ Add Friend</button>
                        <p id="add-peer-feedback" class="p2p-form-feedback p2p-hidden"></p>
                    </form>
                </aside>

                <aside class="panel privacy-panel">
                    <h3>Atur pengalamanmu</h3>
                    <p>Kontrol informasi yang terlihat saat menemukan pasangan baru.</p>
                    <form method="POST" action="{{ route('settings.update') }}">
                        @csrf
                        <label class="toggle-row">Tampilkan nama <input type="checkbox" name="show_name_in_match" value="1" {{ ($preferences->show_name_in_match ?? 1)?'checked':'' }}></label>
                        <label class="toggle-row">Tampilkan NIM <input type="checkbox" name="show_nim_in_match" value="1" {{ ($preferences->show_nim_in_match ?? 0)?'checked':'' }}></label>
                        <input type="hidden" name="allow_friend_requests" value="{{ ($preferences->allow_friend_requests ?? 1)?'1':'0' }}">
                        <input type="hidden" name="message_notifications" value="{{ ($preferences->message_notifications ?? 1)?'1':'0' }}">
                        <button class="secondary-btn" style="width:100%;margin-top:10px" type="submit">Simpan privasi</button>
                    </form>
                    <p class="privacy-note">♧ Jaga privasi dan jangan bagikan informasi sensitif kepada orang yang baru dikenal.</p>
                </aside>
            </div>
        </div>
    </div>

    {{-- STATE 2: SEARCHING STATE (Default hidden) --}}
    <div id="searching-state" class="p2p-hidden">
        <div class="panel p2p-searching-panel">
            <span class="eyebrow">PENCARIAN RANDOM MATCH</span>
            <div class="p2p-pulse-wrap" aria-hidden="true">
                <div class="p2p-pulse-ring"></div>
                <div class="p2p-pulse-ring delay"></div>
                <div class="match-symbol">✳</div>
            </div>
            <h2 id="searching-status">Mencari peer yang tersedia...</h2>
            <p id="searching-substatus">Menghubungkan dengan mahasiswa USU yang online (<span id="searching-countdown">15</span> detik tersisa).</p>

            <div class="p2p-preview-box">
                <video id="preview-video" autoplay muted playsinline></video>
                <div id="preview-video-fallback" class="p2p-video-fallback p2p-hidden">
                    <span>💬</span>
                    <div id="preview-fallback-text">Kamera tidak tersedia. Pencarian tetap dilanjutkan dalam mode chat teks/audio.</div>
                </div>
                <span class="p2p-video-label">Preview Kamera Kamu</span>
            </div>

            <button type="button" class="danger-btn" id="btn-cancel-search">✕ Batal</button>
        </div>
    </div>

    {{-- STATE 3: CONNECTED STATE (Default hidden) --}}
    <div id="connected-state" class="p2p-hidden">
        <div class="p2p-connected-grid">
            {{-- Kolom Kiri: Video & Kontrol Panggilan --}}
            <div class="panel p2p-video-card">
                <div class="p2p-connected-head">
                    <div class="p2p-connected-peer">
                        <span class="eyebrow">TERHUBUNG PEER-TO-PEER</span>
                        <h2 id="remote-peer-name">Mahasiswa USU</h2>
                        <small id="remote-peer-meta">Menyiapkan informasi peer...</small>
                    </div>
                    <div class="p2p-connected-head-actions">
                        <span id="connection-mode-badge" class="p2p-status-pill">
                            <span class="dot"></span>
                            <span id="connection-mode-label">Terhubung</span>
                        </span>
                        <button type="button" class="primary" id="btn-add-friend-connected" style="min-height:36px;padding:0 14px;font-size:11px">+ Add Friend</button>
                    </div>
                </div>

                <div class="p2p-video-stage">
                    <video id="remote-video" autoplay playsinline></video>
                    <div id="remote-video-fallback" class="p2p-video-fallback">
                        <span>👤</span>
                        <div id="remote-fallback-text">Menunggu video lawan bicara atau mode chat teks...</div>
                    </div>
                    <span class="p2p-video-label" id="remote-video-label">Lawan Bicara</span>

                    <div class="p2p-local-pip">
                        <video id="local-video" autoplay muted playsinline></video>
                        <div id="local-video-fallback" class="p2p-video-fallback p2p-hidden">
                            <span>📷</span>
                            <div id="local-fallback-text">Kamera nonaktif</div>
                        </div>
                        <span class="p2p-video-label">Kamu</span>
                    </div>
                </div>

                <div class="p2p-controls-bar">
                    <button type="button" class="outline-btn" id="btn-toggle-mic">🎙 Mute Mic</button>
                    <button type="button" class="outline-btn" id="btn-toggle-cam">📷 Matikan Kamera</button>
                    <button type="button" class="primary" id="btn-next-peer">↻ Next Peer</button>
                    <button type="button" class="danger-btn" id="btn-end-call">✕ Stop / Akhiri</button>
                </div>
            </div>

            {{-- Kolom Kanan: Chat Teks & Kirim File P2P --}}
            <div class="panel p2p-chat-card">
                <div class="p2p-chat-header">
                    <h3>Chat &amp; Kirim File P2P</h3>
                    <small>Langsung · Tanpa Server</small>
                </div>

                <div id="chat-box" class="p2p-chat-box" aria-live="polite"></div>

                <div id="selected-file-bar" class="p2p-selected-file p2p-hidden">
                    <span id="selected-file-name"></span>
                    <button type="button" id="btn-clear-file" aria-label="Hapus file terpilih">×</button>
                </div>

                <form id="chat-form" class="p2p-chat-form">
                    <label class="p2p-file-trigger" title="Pilih file untuk dikirim via P2P">
                        <span>📎 File</span>
                        <input type="file" id="file-input" aria-label="Pilih file untuk dikirim">
                    </label>
                    <input type="text" id="chat-input" placeholder="Ketik pesan teks..." autocomplete="off">
                    <button type="submit" class="primary" id="btn-send-chat">Kirim</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://unpkg.com/peerjs@1.5.4/dist/peerjs.min.js"></script>
<script src="{{ asset('js/p2p-core.js') }}"></script>
@endsection
