@extends('layouts.app')
@section('title','Pesan')
@section('content')
<style>
    .msg-hidden{display:none!important}
    .msg-head-row{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:20px}
    .msg-status-pill{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:20px;background:#edf2e9;color:var(--primary);font-size:10px;font-weight:800;border:1px solid rgba(82,121,111,.10)}
    .msg-status-pill .dot{width:7px;height:7px;border-radius:50%;background:#529e6d}
    .msg-status-pill.connecting{background:#fdf4e3;color:#8a5a18}
    .msg-status-pill.connecting .dot{background:#d4942a}
    .msg-status-pill.offline{background:#fbeae7;color:#984e43}
    .msg-status-pill.offline .dot{background:#c55c4b}

    .msg-alert{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;padding:11px 14px;border-radius:10px;font-size:12px;font-weight:600;border:1px solid rgba(82,121,111,.14)}
    .msg-alert.info{background:#edf2e9;color:var(--primary-dark)}
    .msg-alert.success{background:#eaf3eb;color:#3d6658}
    .msg-alert.warning{background:#fdf4e3;color:#8a5a18;border-color:#efd9af}
    .msg-alert.error{background:#fbeae7;color:#984e43;border-color:#f2ccc5}
    .msg-alert button{border:0;background:none;color:inherit;font-size:16px;font-weight:800;cursor:pointer;padding:0 4px}

    .msg-chat-layout{height:620px;display:grid;grid-template-columns:300px minmax(0,1fr)}
    .msg-sidebar{display:flex;flex-direction:column;min-height:0;background:#fff}
    .msg-sidebar-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px}
    .msg-sidebar-head strong{font-size:12px;color:var(--heading)}
    .msg-sidebar-head small{font-size:10px;color:var(--body);font-weight:700}
    .msg-friend-list{flex:1;overflow-y:auto;display:grid;align-content:start;gap:6px;margin-top:12px;padding-right:2px}

    .msg-friend-item{width:100%;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 11px;border:1px solid transparent;border-radius:12px;background:transparent;text-align:left;cursor:pointer;transition:.15s ease}
    .msg-friend-item:hover{background:#f7f8f3;border-color:var(--border)}
    .msg-friend-item.active{background:#edf2e9;border-color:rgba(82,121,111,.25)}
    .msg-friend-left{display:flex;align-items:center;gap:10px;min-width:0}
    .msg-avatar{width:38px;height:38px;border-radius:11px;background:#e8eee5;color:var(--primary);display:grid;place-items:center;font-weight:800;font-size:13px;flex-shrink:0;position:relative}
    .msg-avatar-dot{position:absolute;right:-2px;bottom:-2px;width:10px;height:10px;border-radius:50%;border:2px solid #fff;background:#b9c2ba}
    .msg-avatar-dot.online{background:#529e6d}
    .msg-friend-meta{min-width:0;display:grid;gap:2px}
    .msg-friend-meta strong{font-size:12px;color:var(--heading);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .msg-friend-meta small{font-size:10px;color:var(--body);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .msg-friend-right{display:flex;flex-direction:column;align-items:flex-end;gap:4px;flex-shrink:0}
    .msg-online-text{font-size:9px;font-weight:800;color:var(--body)}
    .msg-online-text.online{color:#3d6658}
    .msg-online-text.connected{color:var(--primary)}
    .msg-unread-badge{min-width:20px;height:20px;padding:0 6px;border-radius:999px;background:var(--primary);color:#fff;font-size:10px;font-weight:800;display:grid;place-items:center}

    .msg-main-wrap{display:flex;flex-direction:column;min-height:0;min-width:0;background:#fff}
    .msg-empty-panel{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:28px;color:var(--body)}
    .msg-empty-panel>span{width:64px;height:64px;margin-bottom:12px;border-radius:20px;background:#edf2e9;color:var(--primary);display:grid;place-items:center;font-size:27px}
    .msg-empty-panel h2{margin:0 0 6px;font-size:17px;color:var(--heading)}
    .msg-empty-panel p{max-width:380px;margin:0 0 18px;font-size:12px;line-height:1.7}

    .msg-active-chat{flex:1;display:flex;flex-direction:column;min-height:0}
    .msg-chat-header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 18px;border-bottom:1px solid var(--border);background:#fbfcf8}
    .msg-chat-peer{display:flex;align-items:center;gap:10px;min-width:0}
    .msg-back-btn{display:none;min-height:32px;padding:0 10px;font-size:11px}
    .msg-chat-peer-info{min-width:0;display:grid;gap:2px}
    .msg-chat-peer-info h3{margin:0;font-size:14px;color:var(--heading);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .msg-chat-peer-info small{font-size:10px;color:var(--body)}
    .msg-chat-head-actions{display:flex;align-items:center;gap:8px;flex-shrink:0}
    .msg-chat-head-actions button{min-height:32px;padding:0 10px;font-size:10px}

    .msg-chat-box{flex:1;overflow-y:auto;padding:16px 18px;display:flex;flex-direction:column;gap:10px;background:#f7f8f3}
    .msg-bubble{max-width:78%;padding:10px 12px;border-radius:13px;font-size:12px;line-height:1.55;word-break:break-word;display:grid;gap:4px}
    .msg-bubble.me{align-self:flex-end;background:var(--primary);color:#fff;border-bottom-right-radius:4px}
    .msg-bubble.peer{align-self:flex-start;background:#fff;color:var(--heading);border:1px solid var(--border);border-bottom-left-radius:4px}
    .msg-bubble.system{align-self:center;max-width:92%;background:#edf2e9;color:var(--primary-dark);font-size:10px;font-weight:700;padding:6px 12px;border-radius:999px;text-align:center}
    .msg-bubble-meta{font-size:9px;opacity:.75;font-weight:700}
    .msg-file-card{display:grid;gap:6px;padding:8px 10px;border-radius:9px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.22)}
    .msg-bubble.peer .msg-file-card{background:#f7f8f3;border-color:var(--border)}
    .msg-file-preview{max-width:220px;max-height:180px;border-radius:8px;object-fit:cover;display:block}
    .msg-file-link{display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:800;text-decoration:underline;color:inherit}

    .msg-selected-file{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 14px;background:#edf2e9;border-top:1px solid var(--border);font-size:11px;color:var(--primary-dark);font-weight:700}
    .msg-selected-file button{border:0;background:none;color:var(--primary-dark);font-weight:800;cursor:pointer;font-size:14px}

    .msg-chat-form{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:8px;padding:12px 14px;border-top:1px solid var(--border);background:#fff;align-items:center}
    .msg-file-trigger{position:relative;min-height:42px;padding:0 12px;border-radius:10px;border:1px solid var(--border);background:#fbfcf8;color:var(--heading);display:inline-flex;align-items:center;justify-content:center;gap:6px;font-size:11px;font-weight:800;cursor:pointer;overflow:hidden}
    .msg-file-trigger:hover{background:#edf2e9;color:var(--primary)}
    .msg-file-trigger input[type="file"]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}
    .msg-chat-form input[type="text"]{height:42px;width:100%;border:1px solid var(--border);border-radius:10px;background:#fbfcf8;color:var(--heading);padding:0 12px;font-size:12px;outline:none}
    .msg-chat-form input[type="text"]:focus{border-color:#78978d;box-shadow:0 0 0 3px rgba(82,121,111,.10)}

    @media(max-width:760px){
        .msg-chat-layout{height:560px;grid-template-columns:1fr}
        .msg-sidebar.chat-list{display:flex}
        .msg-chat-layout.mobile-in-chat .msg-sidebar.chat-list{display:none}
        .msg-chat-layout:not(.mobile-in-chat) .msg-main-wrap{display:none}
        .msg-back-btn{display:inline-flex}
    }
</style>

<div id="p2p-messages-app"
     data-url-register="{{ route('p2p.register') }}"
     data-url-heartbeat="{{ route('p2p.heartbeat') }}"
     data-url-friends="{{ route('p2p.friends') }}"
     data-url-remove="{{ route('p2p.remove') }}"
     data-url-friends-page="{{ route('friends') }}"
     data-ice-servers="{{ json_encode(config('webrtc.ice_servers', [])) }}">

    <div class="msg-head-row">
        <div class="welcome-head" style="margin-bottom:0">
            <div>
                <span class="eyebrow">DIRECT P2P CHAT</span>
                <h1>Pesan</h1>
                <p class="sub">Kirim pesan teks dan file secara langsung Peer-to-Peer ke teman terverifikasi (tanpa disimpan di server).</p>
            </div>
        </div>
        <span id="msg-peer-badge" class="msg-status-pill connecting">
            <span class="dot"></span>
            <span id="msg-peer-badge-label">Menghubungkan PeerJS...</span>
        </span>
    </div>

    <div id="msg-notification" class="msg-alert info msg-hidden" role="status" aria-live="polite">
        <span id="msg-notification-text"></span>
        <button type="button" id="msg-notification-close" aria-label="Tutup notifikasi">×</button>
    </div>

    <div class="chat-layout msg-chat-layout" id="msg-chat-layout">
        {{-- Sidebar Kiri: Daftar Teman Accepted --}}
        <aside class="chat-list msg-sidebar">
            <div class="msg-sidebar-head">
                <strong>Daftar Teman</strong>
                <small id="msg-friends-summary">0 online</small>
            </div>
            <input class="chat-search" id="msg-friend-search" type="search" aria-label="Cari teman" placeholder="Cari teman atau NIM...">
            <div id="msg-friend-list" class="msg-friend-list">
                <div class="chat-empty">Memuat daftar teman...</div>
            </div>
        </aside>

        {{-- Area Chat Utama --}}
        <div class="msg-main-wrap">
            <section class="msg-empty-panel" id="msg-empty-state">
                <span>▤</span>
                <h2>Pilih teman untuk mulai chat P2P.</h2>
                <p>Klik salah satu teman terverifikasi di sebelah kiri untuk membuka koneksi Peer-to-Peer langsung tanpa Random Match.</p>
                <a class="primary" href="{{ route('friends') }}">♧ Kelola Daftar Teman</a>
            </section>

            <section class="msg-active-chat msg-hidden" id="msg-active-chat">
                <div class="msg-chat-header">
                    <div class="msg-chat-peer">
                        <button type="button" class="outline-btn msg-back-btn" id="btn-msg-back">←</button>
                        <div class="msg-avatar" id="msg-active-avatar">?</div>
                        <div class="msg-chat-peer-info">
                            <h3 id="msg-active-name">Teman</h3>
                            <small id="msg-active-meta">NIM: -</small>
                        </div>
                    </div>
                    <div class="msg-chat-head-actions">
                        <span id="msg-conn-badge" class="msg-status-pill connecting">
                            <span class="dot"></span>
                            <span id="msg-conn-label">Menghubungkan...</span>
                        </span>
                        <button type="button" class="secondary-btn msg-hidden" id="btn-msg-reconnect">↻ Hubungkan</button>
                    </div>
                </div>

                <div id="direct-chat-box" class="msg-chat-box" aria-live="polite"></div>

                <div id="direct-selected-file-bar" class="msg-selected-file msg-hidden">
                    <span id="direct-selected-file-name"></span>
                    <button type="button" id="btn-direct-clear-file" aria-label="Hapus file terpilih">×</button>
                </div>

                <form id="direct-chat-form" class="msg-chat-form">
                    <label class="msg-file-trigger" title="Pilih file untuk dikirim via P2P">
                        <span>📎 File</span>
                        <input type="file" id="direct-file-input" aria-label="Pilih file untuk dikirim">
                    </label>
                    <input type="text" id="direct-chat-input" placeholder="Ketik pesan P2P ke teman..." autocomplete="off">
                    <button type="submit" class="primary" id="btn-direct-send">Kirim</button>
                </form>
            </section>
        </div>
    </div>
</div>

<script src="https://unpkg.com/peerjs@1.5.4/dist/peerjs.min.js"></script>
<script src="{{ asset('js/p2p-messages.js') }}"></script>
@endsection
