/**
 * USUComm Direct P2P Chat (Messages Page)
 * Uses PeerJS with window.AUTH_USER.nim as Peer ID, Laravel /p2p/register & /p2p/heartbeat presence,
 * and direct peer.connect(friendNim) DataChannel for text & file transfers without server storage.
 */
(function () {
    'use strict';

    const HEARTBEAT_INTERVAL_MS = 20000;
    const FRIENDS_REFRESH_INTERVAL_MS = 10000;
    const CONNECT_TIMEOUT_MS = 6000;
    const DC_PING_INTERVAL_MS = 4000;
    const DC_TIMEOUT_MS = 9000;
    const MAX_FILE_SIZE_BYTES = 10 * 1024 * 1024; // 10 MB

    const appRoot = document.getElementById('p2p-messages-app');
    if (!appRoot) {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const authUser = window.AUTH_USER || {};
    const myNim = String(authUser.nim || '').trim();
    const myName = authUser.name || 'Mahasiswa USU';
    const myUserId = Number(authUser.id || 0);

    const urls = {
        register: appRoot.dataset.urlRegister || '/p2p/register',
        heartbeat: appRoot.dataset.urlHeartbeat || '/p2p/heartbeat',
        friends: appRoot.dataset.urlFriends || '/p2p/friends',
        remove: appRoot.dataset.urlRemove || '/p2p/remove',
        friendsPage: appRoot.dataset.urlFriendsPage || '/friends',
    };

    const iceServers = (() => {
        try {
            const parsed = JSON.parse(appRoot.dataset.iceServers || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch (_) {
            return [];
        }
    })();

    const els = {
        chatLayout: document.getElementById('msg-chat-layout'),
        peerBadge: document.getElementById('msg-peer-badge'),
        peerBadgeLabel: document.getElementById('msg-peer-badge-label'),

        notification: document.getElementById('msg-notification'),
        notificationText: document.getElementById('msg-notification-text'),
        notificationClose: document.getElementById('msg-notification-close'),

        friendsSummary: document.getElementById('msg-friends-summary'),
        friendSearch: document.getElementById('msg-friend-search'),
        friendList: document.getElementById('msg-friend-list'),

        emptyState: document.getElementById('msg-empty-state'),
        activeChat: document.getElementById('msg-active-chat'),
        btnBack: document.getElementById('btn-msg-back'),
        activeAvatar: document.getElementById('msg-active-avatar'),
        activeName: document.getElementById('msg-active-name'),
        activeMeta: document.getElementById('msg-active-meta'),
        connBadge: document.getElementById('msg-conn-badge'),
        connLabel: document.getElementById('msg-conn-label'),
        btnReconnect: document.getElementById('btn-msg-reconnect'),

        chatBox: document.getElementById('direct-chat-box'),
        selectedFileBar: document.getElementById('direct-selected-file-bar'),
        selectedFileName: document.getElementById('direct-selected-file-name'),
        btnClearFile: document.getElementById('btn-direct-clear-file'),
        chatForm: document.getElementById('direct-chat-form'),
        fileInput: document.getElementById('direct-file-input'),
        chatInput: document.getElementById('direct-chat-input'),
        btnSend: document.getElementById('btn-direct-send'),
    };

    // Runtime state
    let peer = null;
    let myPeerId = null;
    let unavailableIdRetryCount = 0;
    let heartbeatInterval = null;
    let friendsRefreshInterval = null;
    let notificationTimer = null;

    let friendsList = [];
    let activeFriendNim = null;
    let pendingAutoSelectNim = new URLSearchParams(window.location.search).get('friend')?.trim() || null;

    // Per-friend P2P state maps (keyed by friend NIM)
    const connectionsByNim = new Map();
    const connectTimeoutsByNim = new Map();
    const watchdogsByNim = new Map();
    const messagesByNim = new Map();
    const unreadByNim = new Map();
    const activeObjectUrls = [];

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    function showNotification(message, type = 'info', durationMs = 5000) {
        if (!els.notification || !els.notificationText) return;
        els.notificationText.textContent = message;
        els.notification.className = `msg-alert ${type}`;

        if (notificationTimer) clearTimeout(notificationTimer);
        if (durationMs > 0) {
            notificationTimer = setTimeout(() => {
                els.notification?.classList.add('msg-hidden');
            }, durationMs);
        }
    }

    function setGlobalPeerBadge(status, label) {
        if (!els.peerBadge || !els.peerBadgeLabel) return;
        els.peerBadge.className = `msg-status-pill ${status === 'online' ? '' : status}`.trim();
        els.peerBadgeLabel.textContent = label;
    }

    function setActiveConnBadge(status, label, showReconnect = false) {
        if (!els.connBadge || !els.connLabel) return;
        els.connBadge.className = `msg-status-pill ${status === 'online' ? '' : status}`.trim();
        els.connLabel.textContent = label;
        els.btnReconnect?.classList.toggle('msg-hidden', !showReconnect);
    }

    function formatBytes(bytes) {
        if (!bytes || bytes < 1024) return `${bytes || 0} B`;
        if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }

    function formatTime(timestamp) {
        const d = timestamp ? new Date(timestamp) : new Date();
        return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    }

    async function apiRequest(url, options = {}) {
        const method = options.method || 'GET';
        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        if (method !== 'GET') {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-TOKEN'] = csrfToken;
        }

        const response = await fetch(url, {
            method,
            headers,
            credentials: 'same-origin',
            body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
        });

        let payload = {};
        try {
            payload = await response.json();
        } catch (_) {
            payload = {};
        }
        return { ok: response.ok, status: response.status, data: payload };
    }

    function findFriendByNim(nim) {
        if (!nim) return null;
        return friendsList.find((f) => String(f.nim) === String(nim)) || null;
    }

    // -------------------------------------------------------------------------
    // Backend Presence (Register + 20s Heartbeat + Remove on Unload)
    // -------------------------------------------------------------------------

    async function registerOnServer(peerId) {
        try {
            await apiRequest(urls.register, {
                method: 'POST',
                body: {
                    peer_id: peerId,
                    // Status 'busy' agar Random Match tidak menarik user yang sedang di halaman Pesan,
                    // namun tetap terdeteksi Online oleh daftar teman (updated_at >= now()->subMinute()).
                    status: 'busy',
                },
            });
        } catch (_) {}
    }

    async function sendHeartbeat() {
        if (!myPeerId) return;
        try {
            await apiRequest(urls.heartbeat, {
                method: 'POST',
                body: {
                    peer_id: myPeerId,
                    status: 'busy',
                },
            });
        } catch (_) {}
    }

    function startBackendHeartbeat() {
        if (heartbeatInterval) clearInterval(heartbeatInterval);
        heartbeatInterval = setInterval(sendHeartbeat, HEARTBEAT_INTERVAL_MS);
    }

    function sendBeaconRemove() {
        if (!navigator.sendBeacon || !myPeerId) return;
        try {
            const formData = new FormData();
            formData.append('_token', csrfToken);
            formData.append('peer_id', myPeerId);
            navigator.sendBeacon(urls.remove, formData);
        } catch (_) {}
    }

    // -------------------------------------------------------------------------
    // Friends Sidebar (Accepted Friends + Live Online/Offline Status)
    // -------------------------------------------------------------------------

    async function fetchFriends() {
        try {
            const res = await apiRequest(urls.friends, { method: 'GET' });
            if (!res.ok || !res.data?.ok) return;

            friendsList = Array.isArray(res.data.friends) ? res.data.friends : [];

            const onlineCount = friendsList.filter((f) => f.is_online || isConnectedTo(f.nim)).length;
            if (els.friendsSummary) {
                els.friendsSummary.textContent = `${onlineCount} online · ${friendsList.length} teman`;
            }

            renderFriendsSidebar();

            // Jika URL memiliki ?friend={nim}, otomatis buka chat teman tersebut
            if (pendingAutoSelectNim) {
                const targetNim = pendingAutoSelectNim;
                const matchedFriend = findFriendByNim(targetNim);
                pendingAutoSelectNim = null;

                if (matchedFriend) {
                    selectFriend(matchedFriend.nim);
                } else {
                    showNotification(
                        `NIM ${targetNim} belum ada di daftar teman terverifikasi. Tambahkan & verifikasi terlebih dahulu di halaman Teman.`,
                        'warning',
                        7000
                    );
                }
            } else if (activeFriendNim) {
                updateActiveHeaderMetadata();
            }
        } catch (_) {}
    }

    function renderFriendsSidebar() {
        if (!els.friendList) return;
        const query = (els.friendSearch?.value || '').trim().toLowerCase();

        const filtered = friendsList.filter((friend) => {
            if (!query) return true;
            return (
                String(friend.name || '').toLowerCase().includes(query) ||
                String(friend.nim || '').toLowerCase().includes(query)
            );
        });

        els.friendList.innerHTML = '';

        if (filtered.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'chat-empty';
            empty.textContent = friendsList.length === 0
                ? 'Belum ada teman terverifikasi. Tambahkan teman di menu Teman terlebih dahulu.'
                : 'Tidak ada teman yang cocok dengan pencarian.';
            els.friendList.appendChild(empty);
            return;
        }

        filtered.forEach((friend) => {
            const nim = String(friend.nim || '');
            const connected = isConnectedTo(nim);
            const isOnline = Boolean(friend.is_online || connected);
            const unread = unreadByNim.get(nim) || 0;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `msg-friend-item ${activeFriendNim === nim ? 'active' : ''}`.trim();

            const left = document.createElement('div');
            left.className = 'msg-friend-left';

            const avatar = document.createElement('div');
            avatar.className = 'msg-avatar';
            avatar.textContent = (friend.name || '?').trim().charAt(0).toUpperCase();

            const dot = document.createElement('span');
            dot.className = `msg-avatar-dot ${isOnline ? 'online' : ''}`.trim();
            avatar.appendChild(dot);

            const meta = document.createElement('div');
            meta.className = 'msg-friend-meta';

            const nameEl = document.createElement('strong');
            nameEl.textContent = friend.name || 'Mahasiswa USU';

            const subEl = document.createElement('small');
            subEl.textContent = `NIM: ${nim}`;

            meta.appendChild(nameEl);
            meta.appendChild(subEl);

            left.appendChild(avatar);
            left.appendChild(meta);

            const right = document.createElement('div');
            right.className = 'msg-friend-right';

            const statusText = document.createElement('span');
            if (connected) {
                statusText.className = 'msg-online-text connected';
                statusText.textContent = 'Terhubung';
            } else if (isOnline) {
                statusText.className = 'msg-online-text online';
                statusText.textContent = 'Online';
            } else {
                statusText.className = 'msg-online-text';
                statusText.textContent = 'Offline';
            }
            right.appendChild(statusText);

            if (unread > 0) {
                const badge = document.createElement('span');
                badge.className = 'msg-unread-badge';
                badge.textContent = unread > 99 ? '99+' : String(unread);
                right.appendChild(badge);
            }

            btn.appendChild(left);
            btn.appendChild(right);
            btn.addEventListener('click', () => selectFriend(nim));

            els.friendList.appendChild(btn);
        });
    }

    // -------------------------------------------------------------------------
    // PeerJS Initialization (new Peer(window.AUTH_USER.nim))
    // -------------------------------------------------------------------------

    function initPeerJS() {
        if (typeof window.Peer !== 'function') {
            setGlobalPeerBadge('offline', 'PeerJS gagal dimuat');
            showNotification('Library PeerJS gagal dimuat dari CDN.', 'error', 0);
            return;
        }

        if (!myNim) {
            setGlobalPeerBadge('offline', 'NIM belum diatur');
            showNotification('NIM belum diatur pada profil akun Anda. Lengkapi NIM di Profil Saya.', 'error', 0);
            return;
        }

        setGlobalPeerBadge('connecting', `Menghubungkan (${myNim})...`);

        const peerOptions = iceServers.length > 0
            ? { config: { iceServers } }
            : undefined;

        peer = peerOptions
            ? new window.Peer(myNim, peerOptions)
            : new window.Peer(myNim);

        peer.on('open', async (id) => {
            myPeerId = id;
            unavailableIdRetryCount = 0;

            setGlobalPeerBadge('online', `Online · NIM ${id}`);

            await registerOnServer(id);
            startBackendHeartbeat();

            // Jika teman sudah terpilih sebelum PeerJS selesai open, langsung connect
            if (activeFriendNim && !isConnectedTo(activeFriendNim)) {
                connectToFriend(activeFriendNim);
            }
        });

        peer.on('connection', (incomingConn) => {
            handleIncomingConnection(incomingConn);
        });

        peer.on('disconnected', () => {
            setGlobalPeerBadge('connecting', 'Menghubungkan ulang...');
            if (peer && !peer.destroyed) {
                try {
                    peer.reconnect();
                } catch (_) {}
            }
        });

        peer.on('error', (err) => {
            const errType = err?.type || 'unknown';

            if (errType === 'unavailable-id') {
                if (!myPeerId && unavailableIdRetryCount < 1) {
                    unavailableIdRetryCount += 1;
                    setGlobalPeerBadge('connecting', 'Mengecek sesi NIM...');
                    try {
                        peer.destroy();
                    } catch (_) {}
                    setTimeout(() => {
                        initPeerJS();
                    }, 1000);
                    return;
                }

                myPeerId = null;
                setGlobalPeerBadge('offline', 'NIM Aktif di Tab Lain');
                showNotification(
                    `Peringatan: Akun dengan NIM ${myNim} sedang aktif di tab atau perangkat lain. Tutup tab lain lalu muat ulang halaman ini.`,
                    'warning',
                    0
                );
                return;
            }

            if (errType === 'peer-unavailable') {
                if (activeFriendNim && !isConnectedTo(activeFriendNim)) {
                    clearConnectTimeout(activeFriendNim);
                    setActiveConnBadge('offline', 'Teman Offline', true);
                    appendSystemMessage(
                        activeFriendNim,
                        'Teman sedang offline atau belum membuka USUComm. Klik "Hubungkan" saat teman sudah online.'
                    );
                }
                return;
            }

            if (errType === 'network' || errType === 'server-error' || errType === 'socket-error') {
                setGlobalPeerBadge('offline', 'Gangguan Signaling');
                showNotification('Koneksi ke server signaling PeerJS terganggu.', 'warning');
            }
        });
    }

    // -------------------------------------------------------------------------
    // Direct P2P Connection Management (peer.connect(friendNim) & incoming)
    // -------------------------------------------------------------------------

    function isConnectedTo(nim) {
        const conn = connectionsByNim.get(String(nim));
        return Boolean(conn && conn.open);
    }

    function clearConnectTimeout(nim) {
        const key = String(nim);
        const timer = connectTimeoutsByNim.get(key);
        if (timer) {
            clearTimeout(timer);
            connectTimeoutsByNim.delete(key);
        }
    }

    function stopFriendWatchdog(nim) {
        const key = String(nim);
        const wd = watchdogsByNim.get(key);
        if (wd) {
            clearInterval(wd.ping);
            clearInterval(wd.liveness);
            watchdogsByNim.delete(key);
        }
    }

    function startFriendWatchdog(nim, conn) {
        const key = String(nim);
        stopFriendWatchdog(key);

        const state = {
            lastActivity: Date.now(),
            ping: null,
            liveness: null,
        };

        state.ping = setInterval(() => {
            if (connectionsByNim.get(key) !== conn || !conn.open) {
                stopFriendWatchdog(key);
                return;
            }
            try {
                conn.send({ type: 'ping', ts: Date.now() });
            } catch (_) {
                handleConnectionClosed(key, conn, 'Koneksi P2P terputus.');
            }
        }, DC_PING_INTERVAL_MS);

        state.liveness = setInterval(() => {
            if (connectionsByNim.get(key) !== conn || !conn.open) {
                stopFriendWatchdog(key);
                return;
            }
            if (Date.now() - state.lastActivity > DC_TIMEOUT_MS) {
                handleConnectionClosed(key, conn, 'Teman terputus dari jaringan.');
            }
        }, 1500);

        watchdogsByNim.set(key, state);
    }

    function touchFriendActivity(nim) {
        const wd = watchdogsByNim.get(String(nim));
        if (wd) {
            wd.lastActivity = Date.now();
        }
    }

    function selectFriend(nim) {
        const key = String(nim);
        const friend = findFriendByNim(key);
        if (!friend) return;

        activeFriendNim = key;
        unreadByNim.set(key, 0);

        // Update query string ?friend={nim} tanpa reload
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('friend', key);
            window.history.replaceState({}, '', url.toString());
        } catch (_) {}

        els.chatLayout?.classList.add('mobile-in-chat');
        els.emptyState?.classList.add('msg-hidden');
        els.activeChat?.classList.remove('msg-hidden');

        updateActiveHeaderMetadata();
        renderActiveChatMessages();
        renderFriendsSidebar();
        clearSelectedFile();

        if (isConnectedTo(key)) {
            setActiveConnBadge('online', 'Terhubung P2P', false);
        } else if (myPeerId && peer) {
            connectToFriend(key);
        } else {
            setActiveConnBadge('connecting', 'Menunggu PeerJS...', false);
        }
    }

    function updateActiveHeaderMetadata() {
        const friend = findFriendByNim(activeFriendNim);
        if (!friend) return;

        if (els.activeAvatar) {
            els.activeAvatar.textContent = (friend.name || '?').trim().charAt(0).toUpperCase();
        }
        if (els.activeName) {
            els.activeName.textContent = friend.name || 'Teman';
        }
        if (els.activeMeta) {
            const parts = [
                `NIM: ${friend.nim}`,
                friend.faculty,
                friend.is_online || isConnectedTo(friend.nim) ? 'Online' : 'Offline',
            ].filter(Boolean);
            els.activeMeta.textContent = parts.join(' · ');
        }
    }

    function connectToFriend(friendNim) {
        const key = String(friendNim);
        if (!peer || !myPeerId || !key || key === myPeerId) return;

        const existing = connectionsByNim.get(key);
        if (existing && existing.open) {
            if (activeFriendNim === key) {
                setActiveConnBadge('online', 'Terhubung P2P', false);
            }
            return;
        }

        clearConnectTimeout(key);
        if (existing) {
            try {
                existing.close();
            } catch (_) {}
            connectionsByNim.delete(key);
        }

        if (activeFriendNim === key) {
            setActiveConnBadge('connecting', 'Menghubungkan P2P...', false);
        }

        let conn;
        try {
            conn = peer.connect(key, {
                reliable: true,
                metadata: {
                    userId: myUserId,
                    name: myName,
                    nim: myNim,
                    mode: 'direct-chat',
                },
            });
        } catch (_) {
            if (activeFriendNim === key) {
                setActiveConnBadge('offline', 'Gagal Menghubungkan', true);
            }
            return;
        }

        connectionsByNim.set(key, conn);
        attachDataConnectionHandlers(key, conn);

        const timeoutId = setTimeout(() => {
            if (connectionsByNim.get(key) !== conn) return;
            if (!conn.open) {
                connectionsByNim.delete(key);
                try {
                    conn.close();
                } catch (_) {}
                if (activeFriendNim === key) {
                    setActiveConnBadge('offline', 'Teman Offline', true);
                    appendSystemMessage(
                        key,
                        'Tidak dapat terhubung saat ini (teman kemungkinan sedang offline). Klik "Hubungkan" untuk mencoba lagi.'
                    );
                }
                renderFriendsSidebar();
            }
        }, CONNECT_TIMEOUT_MS);

        connectTimeoutsByNim.set(key, timeoutId);
    }

    function handleIncomingConnection(incomingConn) {
        const remoteNim = String(incomingConn.peer || '').trim();
        if (!remoteNim || remoteNim === myPeerId) return;

        // Tangani glare jika kedua teman memanggil peer.connect() bersamaan
        const existing = connectionsByNim.get(remoteNim);
        if (existing && existing !== incomingConn) {
            if (existing.open) {
                // Sudah ada koneksi terbuka, tutup duplikat masuk
                incomingConn.on('open', () => {
                    try {
                        incomingConn.close();
                    } catch (_) {}
                });
                return;
            }
            if (myNim && myNim < remoteNim) {
                incomingConn.on('open', () => {
                    try {
                        incomingConn.close();
                    } catch (_) {}
                });
                return;
            }
            clearConnectTimeout(remoteNim);
            try {
                existing.close();
            } catch (_) {}
        }

        connectionsByNim.set(remoteNim, incomingConn);
        attachDataConnectionHandlers(remoteNim, incomingConn);

        // Jika teman baru belum masuk cache sidebar, refresh daftar teman
        if (!findFriendByNim(remoteNim)) {
            fetchFriends();
        }
    }

    function attachDataConnectionHandlers(remoteNim, conn) {
        conn.on('open', () => {
            if (connectionsByNim.get(remoteNim) !== conn) return;

            clearConnectTimeout(remoteNim);
            startFriendWatchdog(remoteNim, conn);

            if (activeFriendNim === remoteNim) {
                setActiveConnBadge('online', 'Terhubung P2P', false);
            }

            appendSystemMessage(remoteNim, 'Terhubung langsung secara Peer-to-Peer.');
            renderFriendsSidebar();
        });

        conn.on('data', (data) => {
            if (connectionsByNim.get(remoteNim) !== conn) return;
            touchFriendActivity(remoteNim);
            handleIncomingData(remoteNim, conn, data);
        });

        conn.on('close', () => {
            if (connectionsByNim.get(remoteNim) !== conn) return;
            handleConnectionClosed(remoteNim, conn, 'Koneksi P2P dengan teman berakhir.');
        });

        conn.on('error', () => {
            if (connectionsByNim.get(remoteNim) !== conn) return;
            handleConnectionClosed(remoteNim, conn, 'Terjadi gangguan koneksi P2P.');
        });
    }

    function handleConnectionClosed(remoteNim, conn, systemNotice) {
        clearConnectTimeout(remoteNim);
        stopFriendWatchdog(remoteNim);

        if (connectionsByNim.get(remoteNim) === conn) {
            connectionsByNim.delete(remoteNim);
        }

        try {
            conn.close();
        } catch (_) {}

        if (activeFriendNim === remoteNim) {
            setActiveConnBadge('offline', 'Terputus / Offline', true);
        }
        if (systemNotice) {
            appendSystemMessage(remoteNim, systemNotice);
        }
        renderFriendsSidebar();
    }

    function handleIncomingData(remoteNim, conn, data) {
        if (!data || typeof data !== 'object') {
            if (typeof data === 'string' && data.trim() !== '') {
                recordIncomingMessage(remoteNim, {
                    kind: 'text',
                    role: 'peer',
                    sender: findFriendByNim(remoteNim)?.name || remoteNim,
                    text: data,
                    timestamp: Date.now(),
                });
            }
            return;
        }

        switch (data.type) {
            case 'ping':
                if (conn.open) {
                    try {
                        conn.send({ type: 'pong', ts: Date.now() });
                    } catch (_) {}
                }
                return;

            case 'pong':
                return;

            case 'bye':
                handleConnectionClosed(remoteNim, conn, 'Teman menutup halaman pesan.');
                return;

            case 'chat': {
                const text = typeof data.text === 'string' ? data.text : '';
                if (text.trim() === '') return;

                const senderName = data.senderName || findFriendByNim(remoteNim)?.name || remoteNim;
                recordIncomingMessage(remoteNim, {
                    kind: 'text',
                    role: 'peer',
                    sender: senderName,
                    text,
                    timestamp: data.timestamp || Date.now(),
                });
                return;
            }

            case 'file': {
                const fileName = String(data.fileName || 'file-diterima');
                const fileType = String(data.fileType || 'application/octet-stream');
                let blob = null;

                try {
                    if (data.fileData instanceof Blob) {
                        blob = data.fileData;
                    } else if (data.fileData instanceof ArrayBuffer || ArrayBuffer.isView(data.fileData)) {
                        blob = new Blob([data.fileData], { type: fileType });
                    } else if (typeof data.fileData === 'string') {
                        const base64Part = data.fileData.includes(',')
                            ? data.fileData.split(',')[1]
                            : data.fileData;
                        const binary = atob(base64Part);
                        const bytes = new Uint8Array(binary.length);
                        for (let i = 0; i < binary.length; i += 1) {
                            bytes[i] = binary.charCodeAt(i);
                        }
                        blob = new Blob([bytes], { type: fileType });
                    }
                } catch (_) {
                    blob = null;
                }

                if (!blob) {
                    appendSystemMessage(remoteNim, `Gagal memproses file masuk: ${fileName}`);
                    return;
                }

                const objectUrl = URL.createObjectURL(blob);
                activeObjectUrls.push(objectUrl);

                const senderName = data.senderName || findFriendByNim(remoteNim)?.name || remoteNim;
                recordIncomingMessage(remoteNim, {
                    kind: 'file',
                    role: 'peer',
                    sender: senderName,
                    fileName,
                    fileType,
                    fileSize: data.fileSize || blob.size,
                    objectUrl,
                    timestamp: data.timestamp || Date.now(),
                });
                return;
            }

            default:
                break;
        }
    }

    // -------------------------------------------------------------------------
    // In-Memory Message Store & Rendering (Client-Only, Zero Server Storage)
    // -------------------------------------------------------------------------

    function pushMessage(nim, entry) {
        const key = String(nim);
        if (!messagesByNim.has(key)) {
            messagesByNim.set(key, []);
        }
        messagesByNim.get(key).push(entry);

        if (activeFriendNim === key) {
            appendBubbleToDom(entry);
        }
    }

    function recordIncomingMessage(remoteNim, entry) {
        pushMessage(remoteNim, entry);

        if (activeFriendNim !== String(remoteNim)) {
            const prev = unreadByNim.get(String(remoteNim)) || 0;
            unreadByNim.set(String(remoteNim), prev + 1);
            renderFriendsSidebar();

            const friend = findFriendByNim(remoteNim);
            showNotification(`Pesan P2P baru dari ${friend?.name || remoteNim}.`, 'info', 4000);
        }
    }

    function appendSystemMessage(nim, text) {
        const key = String(nim);
        const list = messagesByNim.get(key) || [];
        const last = list[list.length - 1];
        if (last && last.kind === 'system' && last.text === text) {
            return;
        }
        pushMessage(key, {
            kind: 'system',
            text,
            timestamp: Date.now(),
        });
    }

    function renderActiveChatMessages() {
        if (!els.chatBox) return;
        els.chatBox.innerHTML = '';

        const list = messagesByNim.get(String(activeFriendNim)) || [];
        list.forEach(appendBubbleToDom);
    }

    function appendBubbleToDom(entry) {
        if (!els.chatBox) return;

        if (entry.kind === 'system') {
            const msg = document.createElement('div');
            msg.className = 'msg-bubble system';
            msg.textContent = entry.text;
            els.chatBox.appendChild(msg);
            els.chatBox.scrollTop = els.chatBox.scrollHeight;
            return;
        }

        const bubble = document.createElement('div');
        bubble.className = `msg-bubble ${entry.role}`;

        const meta = document.createElement('div');
        meta.className = 'msg-bubble-meta';
        meta.textContent = `${entry.sender} · ${formatTime(entry.timestamp)}`;
        bubble.appendChild(meta);

        if (entry.kind === 'file') {
            const card = document.createElement('div');
            card.className = 'msg-file-card';

            if (entry.fileType && entry.fileType.startsWith('image/')) {
                const img = document.createElement('img');
                img.src = entry.objectUrl;
                img.alt = entry.fileName;
                img.className = 'msg-file-preview';
                card.appendChild(img);
            }

            const link = document.createElement('a');
            link.href = entry.objectUrl;
            link.download = entry.fileName;
            link.className = 'msg-file-link';
            link.textContent = `📎 ${entry.fileName} (${formatBytes(entry.fileSize)})`;
            card.appendChild(link);

            bubble.appendChild(card);
        } else {
            const body = document.createElement('div');
            body.textContent = entry.text;
            bubble.appendChild(body);
        }

        els.chatBox.appendChild(bubble);
        els.chatBox.scrollTop = els.chatBox.scrollHeight;
    }

    // -------------------------------------------------------------------------
    // Sending Text & File over Direct DataChannel
    // -------------------------------------------------------------------------

    async function handleChatSubmit(event) {
        event.preventDefault();
        if (!activeFriendNim) return;

        const conn = connectionsByNim.get(activeFriendNim);
        if (!conn || !conn.open) {
            showNotification(
                'Belum terhubung P2P dengan teman ini. Pastikan teman sedang online lalu klik "Hubungkan".',
                'warning'
            );
            return;
        }

        const text = (els.chatInput?.value || '').trim();
        const file = els.fileInput?.files?.[0] || null;
        if (!text && !file) return;

        if (text) {
            const timestamp = Date.now();
            try {
                conn.send({
                    type: 'chat',
                    text,
                    senderName: myName,
                    timestamp,
                });
                pushMessage(activeFriendNim, {
                    kind: 'text',
                    role: 'me',
                    sender: 'Kamu',
                    text,
                    timestamp,
                });
                if (els.chatInput) els.chatInput.value = '';
            } catch (_) {
                showNotification('Gagal mengirim pesan teks P2P.', 'error');
            }
        }

        if (file) {
            await sendFileDirect(activeFriendNim, conn, file);
        }
    }

    async function sendFileDirect(targetNim, conn, file) {
        if (file.size > MAX_FILE_SIZE_BYTES) {
            showNotification(
                `Ukuran file (${formatBytes(file.size)}) melebihi batas maksimal ${formatBytes(MAX_FILE_SIZE_BYTES)}.`,
                'warning'
            );
            clearSelectedFile();
            return;
        }

        if (els.btnSend) els.btnSend.disabled = true;

        try {
            const arrayBuffer = await file.arrayBuffer();
            const fileType = file.type || 'application/octet-stream';
            const timestamp = Date.now();

            conn.send({
                type: 'file',
                fileName: file.name,
                fileType,
                fileData: arrayBuffer,
                fileSize: file.size,
                senderName: myName,
                timestamp,
            });

            const localBlob = new Blob([arrayBuffer], { type: fileType });
            const localUrl = URL.createObjectURL(localBlob);
            activeObjectUrls.push(localUrl);

            pushMessage(targetNim, {
                kind: 'file',
                role: 'me',
                sender: 'Kamu',
                fileName: file.name,
                fileType,
                fileSize: file.size,
                objectUrl: localUrl,
                timestamp,
            });

            clearSelectedFile();
        } catch (_) {
            showNotification('Gagal mengirim file via DataChannel P2P.', 'error');
        } finally {
            if (els.btnSend) els.btnSend.disabled = false;
        }
    }

    function clearSelectedFile() {
        if (els.fileInput) els.fileInput.value = '';
        if (els.selectedFileName) els.selectedFileName.textContent = '';
        els.selectedFileBar?.classList.add('msg-hidden');
    }

    // -------------------------------------------------------------------------
    // Event Binding & Bootstrapping
    // -------------------------------------------------------------------------

    function bindEvents() {
        els.notificationClose?.addEventListener('click', () => {
            els.notification?.classList.add('msg-hidden');
        });

        els.friendSearch?.addEventListener('input', renderFriendsSidebar);

        els.btnBack?.addEventListener('click', () => {
            els.chatLayout?.classList.remove('mobile-in-chat');
        });

        els.btnReconnect?.addEventListener('click', () => {
            if (activeFriendNim) {
                connectToFriend(activeFriendNim);
            }
        });

        els.fileInput?.addEventListener('change', () => {
            const file = els.fileInput.files?.[0];
            if (!file) {
                clearSelectedFile();
                return;
            }
            if (file.size > MAX_FILE_SIZE_BYTES) {
                showNotification(
                    `File melebihi batas maksimal ${formatBytes(MAX_FILE_SIZE_BYTES)}.`,
                    'warning'
                );
                clearSelectedFile();
                return;
            }
            if (els.selectedFileName) {
                els.selectedFileName.textContent = `📎 Siap kirim: ${file.name} (${formatBytes(file.size)})`;
            }
            els.selectedFileBar?.classList.remove('msg-hidden');
        });

        els.btnClearFile?.addEventListener('click', clearSelectedFile);
        els.chatForm?.addEventListener('submit', handleChatSubmit);

        window.addEventListener('beforeunload', () => {
            connectionsByNim.forEach((conn) => {
                if (conn && conn.open) {
                    try {
                        conn.send({ type: 'bye' });
                    } catch (_) {}
                }
            });
            sendBeaconRemove();
            if (peer && !peer.destroyed) {
                try {
                    peer.destroy();
                } catch (_) {}
            }
            while (activeObjectUrls.length > 0) {
                try {
                    URL.revokeObjectURL(activeObjectUrls.pop());
                } catch (_) {}
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        bindEvents();
        initPeerJS();
        fetchFriends();
        friendsRefreshInterval = setInterval(fetchFriends, FRIENDS_REFRESH_INTERVAL_MS);
    });
})();
