/**
 * USUComm Peer-to-Peer Core (PeerJS NIM-based ID + Verified Friendships + Auto-Requeue on Skip)
 * Single-Page 3-State UI Transition: lobby -> searching -> connected
 * No chat messages or files are ever sent to or stored on the Laravel server.
 */
(function () {
    'use strict';

    const HEARTBEAT_INTERVAL_MS = 20000;
    const PEERS_REFRESH_INTERVAL_MS = 10000;
    const SEARCH_POLL_INTERVAL_MS = 3000;
    const SEARCH_MAX_TIMEOUT_MS = 15000;
    const GHOST_WATCHDOG_MS = 6000;
    const DC_PING_INTERVAL_MS = 3000;
    const DC_TIMEOUT_MS = 7000;
    const MAX_FILE_SIZE_BYTES = 10 * 1024 * 1024; // 10 MB

    const appRoot = document.getElementById('p2p-app');
    if (!appRoot) {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const authUser = window.AUTH_USER || {};

    const config = {
        userId: Number(authUser.id || appRoot.dataset.userId || 0),
        userName: authUser.name || appRoot.dataset.userName || 'Mahasiswa USU',
        userNim: String(authUser.nim || appRoot.dataset.userNim || '').trim(),
        userFaculty: authUser.faculty || appRoot.dataset.userFaculty || '',
        showName: appRoot.dataset.showName === '1',
        showNim: appRoot.dataset.showNim === '1',
        urls: {
            register: appRoot.dataset.urlRegister || '/p2p/register',
            heartbeat: appRoot.dataset.urlHeartbeat || '/p2p/heartbeat',
            peers: appRoot.dataset.urlPeers || '/p2p/peers',
            addPeer: appRoot.dataset.urlAddPeer || '/p2p/add-peer',
            randomMatch: appRoot.dataset.urlRandomMatch || '/p2p/random-match',
            remove: appRoot.dataset.urlRemove || '/p2p/remove',
            usersSearch: appRoot.dataset.urlUsersSearch || '/p2p/users/search',
            friendRequest: appRoot.dataset.urlFriendRequest || '/p2p/friend-request',
            friends: appRoot.dataset.urlFriends || '/p2p/friends',
            friendRespond: appRoot.dataset.urlFriendRespond || '/p2p/friend-respond',
            messages: appRoot.dataset.urlMessages || '/messages',
        },
        iceServers: (() => {
            try {
                const parsed = JSON.parse(appRoot.dataset.iceServers || '[]');
                return Array.isArray(parsed) ? parsed : [];
            } catch (_) {
                return [];
            }
        })(),
    };

    // DOM references
    const els = {
        notification: document.getElementById('p2p-notification'),
        notificationText: document.getElementById('p2p-notification-text'),
        notificationClose: document.getElementById('p2p-notification-close'),

        lobbyState: document.getElementById('lobby-state'),
        searchingState: document.getElementById('searching-state'),
        connectedState: document.getElementById('connected-state'),

        peerConnectionBadge: document.getElementById('peer-connection-badge'),
        peerConnectionLabel: document.getElementById('peer-connection-label'),
        myPeerId: document.getElementById('my-peer-id'),
        btnCopyPeerId: document.getElementById('btn-copy-peer-id'),
        btnRandomMatch: document.getElementById('btn-random-match'),
        matchStatus: document.getElementById('matchStatus'),

        btnRefreshPeers: document.getElementById('btn-refresh-peers'),
        onlinePeersCount: document.getElementById('online-peers-count'),
        onlinePeersList: document.getElementById('online-peers-list'),
        savedPeersCount: document.getElementById('saved-peers-count'),
        savedPeersList: document.getElementById('saved-peers-list'),

        addPeerForm: document.getElementById('add-peer-form'),
        addPeerInput: document.getElementById('add-peer-input'),
        btnAddPeer: document.getElementById('btn-add-peer'),
        addPeerFeedback: document.getElementById('add-peer-feedback'),

        searchingStatus: document.getElementById('searching-status'),
        searchingSubstatus: document.getElementById('searching-substatus'),
        searchingCountdown: document.getElementById('searching-countdown'),
        previewVideo: document.getElementById('preview-video'),
        previewFallback: document.getElementById('preview-video-fallback'),
        previewFallbackText: document.getElementById('preview-fallback-text'),
        btnCancelSearch: document.getElementById('btn-cancel-search'),

        remotePeerName: document.getElementById('remote-peer-name'),
        remotePeerMeta: document.getElementById('remote-peer-meta'),
        connectionModeLabel: document.getElementById('connection-mode-label'),
        btnAddFriendConnected: document.getElementById('btn-add-friend-connected'),
        remoteVideo: document.getElementById('remote-video'),
        remoteVideoFallback: document.getElementById('remote-video-fallback'),
        remoteFallbackText: document.getElementById('remote-fallback-text'),
        remoteVideoLabel: document.getElementById('remote-video-label'),
        localVideo: document.getElementById('local-video'),
        localVideoFallback: document.getElementById('local-video-fallback'),
        localFallbackText: document.getElementById('local-fallback-text'),

        btnToggleMic: document.getElementById('btn-toggle-mic'),
        btnToggleCam: document.getElementById('btn-toggle-cam'),
        btnNextPeer: document.getElementById('btn-next-peer'),
        btnEndCall: document.getElementById('btn-end-call'),

        chatBox: document.getElementById('chat-box'),
        chatForm: document.getElementById('chat-form'),
        chatInput: document.getElementById('chat-input'),
        fileInput: document.getElementById('file-input'),
        btnSendChat: document.getElementById('btn-send-chat'),
        selectedFileBar: document.getElementById('selected-file-bar'),
        selectedFileName: document.getElementById('selected-file-name'),
        btnClearFile: document.getElementById('btn-clear-file'),
    };

    // Runtime state
    let peer = null;
    let myPeerId = null;
    let unavailableIdRetryCount = 0;
    let currentState = 'lobby'; // 'lobby' | 'searching' | 'connected'

    let localStream = null;
    let localStreamPromise = null;
    let currentRemoteStream = null;
    let mediaMode = 'none'; // 'video-audio' | 'audio-only' | 'text-only' | 'none'
    let isMicMuted = false;
    let isCamOff = false;

    let currentConn = null;
    let currentCall = null;
    let remotePeerInfo = null;

    let isConnecting = false;
    let isSkippedByRemote = false;
    let pendingTargetPeerId = null;
    let searchSessionToken = 0;
    let isPollingMatch = false;

    let heartbeatInterval = null;
    let peersRefreshInterval = null;
    let searchPollInterval = null;
    let searchTimeoutTimer = null;
    let searchCountdownInterval = null;
    let ghostWatchdogTimer = null;
    let dcPingInterval = null;
    let dcLivenessInterval = null;
    let lastRemoteActivityAt = 0;
    let notificationTimer = null;

    let cachedOnlinePeers = [];
    let cachedSavedPeers = [];
    const activeObjectUrls = [];

    // -------------------------------------------------------------------------
    // Utility Helpers
    // -------------------------------------------------------------------------

    function showNotification(message, type = 'info', durationMs = 6000) {
        if (!els.notification || !els.notificationText) return;
        els.notificationText.textContent = message;
        els.notification.className = `p2p-notification ${type}`;

        if (notificationTimer) {
            clearTimeout(notificationTimer);
            notificationTimer = null;
        }
        if (durationMs > 0) {
            notificationTimer = setTimeout(() => {
                hideNotification();
            }, durationMs);
        }
    }

    function hideNotification() {
        if (!els.notification) return;
        els.notification.classList.add('p2p-hidden');
        if (notificationTimer) {
            clearTimeout(notificationTimer);
            notificationTimer = null;
        }
    }

    function setPeerBadge(status, label) {
        if (!els.peerConnectionBadge || !els.peerConnectionLabel) return;
        els.peerConnectionBadge.className = `p2p-status-pill ${status === 'online' ? '' : status}`.trim();
        els.peerConnectionLabel.textContent = label;
    }

    function getLocalDisplayName() {
        return config.showName ? config.userName : 'Mahasiswa USU (Anonim)';
    }

    function buildLocalMetadata() {
        return {
            userId: config.userId,
            name: getLocalDisplayName(),
            nim: config.showNim ? config.userNim : '',
            peerNim: config.userNim,
            faculty: config.userFaculty || '',
        };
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

    // -------------------------------------------------------------------------
    // 1. 3-State UI Transition
    // -------------------------------------------------------------------------

    function switchUIState(state) {
        if (!['lobby', 'searching', 'connected'].includes(state)) {
            return;
        }

        currentState = state;

        els.lobbyState?.classList.toggle('p2p-hidden', state !== 'lobby');
        els.searchingState?.classList.toggle('p2p-hidden', state !== 'searching');
        els.connectedState?.classList.toggle('p2p-hidden', state !== 'connected');

        syncVideoElementsForState(state);

        if (myPeerId) {
            const backendStatus = state === 'connected' ? 'busy' : 'available';
            sendHeartbeat(backendStatus);
        }
    }

    function syncVideoElementsForState(state) {
        if (state === 'lobby') {
            if (els.previewVideo) els.previewVideo.srcObject = null;
            if (els.localVideo) els.localVideo.srcObject = null;
            if (els.remoteVideo) els.remoteVideo.srcObject = null;
            return;
        }

        if (state === 'searching') {
            if (els.localVideo) els.localVideo.srcObject = null;
            if (els.remoteVideo) els.remoteVideo.srcObject = null;
            attachLocalStreamToElement(els.previewVideo, els.previewFallback, els.previewFallbackText);
            return;
        }

        if (state === 'connected') {
            if (els.previewVideo) els.previewVideo.srcObject = null;
            attachLocalStreamToElement(els.localVideo, els.localVideoFallback, els.localFallbackText);
            attachRemoteStreamToElement(currentRemoteStream);
            updateMediaControlButtons();
        }
    }

    function attachLocalStreamToElement(videoEl, fallbackEl, fallbackTextEl) {
        if (!videoEl) return;

        const hasLiveVideo = Boolean(
            localStream &&
            localStream.getVideoTracks().some((t) => t.readyState === 'live' && t.enabled)
        );

        if (localStream && localStream.getVideoTracks().length > 0 && hasLiveVideo) {
            videoEl.srcObject = localStream;
            videoEl.muted = true;
            videoEl.play().catch(() => {});
            fallbackEl?.classList.add('p2p-hidden');
        } else {
            videoEl.srcObject = null;
            fallbackEl?.classList.remove('p2p-hidden');
            if (fallbackTextEl) {
                if (mediaMode === 'audio-only') {
                    fallbackTextEl.textContent = 'Mode Audio Saja (tanpa kamera)';
                } else if (mediaMode === 'text-only' || !localStream) {
                    fallbackTextEl.textContent = 'Mode Chat Teks & File (kamera/mic nonaktif)';
                } else if (isCamOff) {
                    fallbackTextEl.textContent = 'Kamera dimatikan';
                } else {
                    fallbackTextEl.textContent = 'Kamera tidak tersedia';
                }
            }
        }
    }

    function attachRemoteStreamToElement(stream) {
        if (!els.remoteVideo) return;

        if (!stream) {
            els.remoteVideo.srcObject = null;
            els.remoteVideoFallback?.classList.remove('p2p-hidden');
            if (els.remoteFallbackText) {
                els.remoteFallbackText.textContent = 'Mode chat teks/file atau menunggu video lawan bicara...';
            }
            return;
        }

        els.remoteVideo.srcObject = stream;
        els.remoteVideo.play().catch(() => {});

        const hasRemoteVideo = stream.getVideoTracks().some((t) => t.readyState === 'live');
        if (hasRemoteVideo) {
            els.remoteVideoFallback?.classList.add('p2p-hidden');
        } else {
            els.remoteVideoFallback?.classList.remove('p2p-hidden');
            if (els.remoteFallbackText) {
                els.remoteFallbackText.textContent = 'Lawan bicara terhubung dalam mode Audio + Chat.';
            }
        }
    }

    // -------------------------------------------------------------------------
    // 2. Safe Local Media Acquisition (Video+Audio -> Audio -> Null)
    // -------------------------------------------------------------------------

    async function getSafeLocalStream() {
        if (localStream && localStream.getTracks().some((track) => track.readyState === 'live')) {
            return localStream;
        }

        if (localStreamPromise) {
            return localStreamPromise;
        }

        localStreamPromise = (async () => {
            if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
                localStream = null;
                mediaMode = 'text-only';
                isMicMuted = true;
                isCamOff = true;
                showNotification(
                    'Browser tidak mendukung akses kamera/mikrofon (atau memerlukan HTTPS). Melanjutkan dalam mode chat teks & file.',
                    'warning'
                );
                updateMediaControlButtons();
                return null;
            }

            try {
                const stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
                localStream = stream;
                mediaMode = 'video-audio';
                isMicMuted = false;
                isCamOff = false;
                updateMediaControlButtons();
                return localStream;
            } catch (_) {
                try {
                    const audioStream = await navigator.mediaDevices.getUserMedia({ video: false, audio: true });
                    localStream = audioStream;
                    mediaMode = 'audio-only';
                    isMicMuted = false;
                    isCamOff = true;
                    showNotification(
                        'Kamera tidak ditemukan atau izin ditolak. Koneksi dilanjutkan dalam mode Audio + Chat teks/file.',
                        'warning'
                    );
                    updateMediaControlButtons();
                    return localStream;
                } catch (_) {
                    localStream = null;
                    mediaMode = 'text-only';
                    isMicMuted = true;
                    isCamOff = true;
                    showNotification(
                        'Kamera dan mikrofon tidak ditemukan atau diblokir. Koneksi tetap dilanjutkan dalam mode chat teks & file.',
                        'warning'
                    );
                    updateMediaControlButtons();
                    return null;
                }
            }
        })();

        try {
            return await localStreamPromise;
        } finally {
            localStreamPromise = null;
        }
    }

    function stopLocalStream() {
        localStreamPromise = null;
        if (localStream) {
            localStream.getTracks().forEach((track) => {
                try {
                    track.stop();
                } catch (_) {}
            });
        }
        localStream = null;
        mediaMode = 'none';
        isMicMuted = false;
        isCamOff = false;

        if (els.previewVideo) els.previewVideo.srcObject = null;
        if (els.localVideo) els.localVideo.srcObject = null;
        updateMediaControlButtons();
    }

    function updateMediaControlButtons() {
        const hasAudio = Boolean(localStream && localStream.getAudioTracks().length > 0);
        const hasVideo = Boolean(localStream && localStream.getVideoTracks().length > 0);

        if (els.btnToggleMic) {
            els.btnToggleMic.disabled = !hasAudio;
            els.btnToggleMic.classList.toggle('is-muted', hasAudio && isMicMuted);
            els.btnToggleMic.textContent = !hasAudio
                ? '🎙 Mic Tidak Tersedia'
                : (isMicMuted ? '🔇 Unmute Mic' : '🎙 Mute Mic');
        }

        if (els.btnToggleCam) {
            els.btnToggleCam.disabled = !hasVideo;
            els.btnToggleCam.classList.toggle('is-muted', hasVideo && isCamOff);
            els.btnToggleCam.textContent = !hasVideo
                ? '📷 Kamera Tidak Tersedia'
                : (isCamOff ? '🚫 Nyalakan Kamera' : '📷 Matikan Kamera');
        }

        if (els.connectionModeLabel) {
            if (mediaMode === 'video-audio') {
                els.connectionModeLabel.textContent = 'Video & Audio P2P';
            } else if (mediaMode === 'audio-only') {
                els.connectionModeLabel.textContent = 'Audio & Chat P2P';
            } else {
                els.connectionModeLabel.textContent = 'Mode Chat Teks & File';
            }
        }
    }

    function toggleMic() {
        if (!localStream) return;
        const audioTracks = localStream.getAudioTracks();
        if (audioTracks.length === 0) return;

        isMicMuted = !isMicMuted;
        audioTracks.forEach((track) => {
            track.enabled = !isMicMuted;
        });
        updateMediaControlButtons();
    }

    function toggleCamera() {
        if (!localStream) return;
        const videoTracks = localStream.getVideoTracks();
        if (videoTracks.length === 0) return;

        isCamOff = !isCamOff;
        videoTracks.forEach((track) => {
            track.enabled = !isCamOff;
        });
        attachLocalStreamToElement(els.localVideo, els.localVideoFallback, els.localFallbackText);
        updateMediaControlButtons();
    }

    // -------------------------------------------------------------------------
    // 3. Backend Peer Directory & Verified Friendships
    // -------------------------------------------------------------------------

    async function registerPeerOnServer(peerId) {
        try {
            const res = await apiRequest(config.urls.register, {
                method: 'POST',
                body: {
                    peer_id: peerId,
                    status: currentState === 'connected' ? 'busy' : 'available',
                },
            });

            if (!res.ok) {
                showNotification(res.data?.message || 'Gagal mendaftarkan Peer ID ke server.', 'error');
                return false;
            }
            return true;
        } catch (_) {
            showNotification('Gagal menghubungi server untuk registrasi Peer ID.', 'error');
            return false;
        }
    }

    async function sendHeartbeat(explicitStatus = null) {
        if (!myPeerId) return;
        const status = explicitStatus || (currentState === 'connected' ? 'busy' : 'available');
        try {
            await apiRequest(config.urls.heartbeat, {
                method: 'POST',
                body: {
                    peer_id: myPeerId,
                    status,
                },
            });
        } catch (_) {
            // Silent retry on next 20s heartbeat tick
        }
    }

    function startBackendHeartbeat() {
        if (heartbeatInterval) clearInterval(heartbeatInterval);
        heartbeatInterval = setInterval(() => {
            sendHeartbeat();
        }, HEARTBEAT_INTERVAL_MS);
    }

    function sendBeaconRemove() {
        if (!navigator.sendBeacon || !myPeerId) return;
        try {
            const formData = new FormData();
            formData.append('_token', csrfToken);
            formData.append('peer_id', myPeerId);
            navigator.sendBeacon(config.urls.remove, formData);
        } catch (_) {}
    }

    async function fetchPeers() {
        try {
            const res = await apiRequest(config.urls.peers, { method: 'GET' });
            if (!res.ok) return;

            cachedOnlinePeers = Array.isArray(res.data?.peers) ? res.data.peers : [];
            cachedSavedPeers = Array.isArray(res.data?.saved_peers) ? res.data.saved_peers : [];

            renderOnlinePeers(cachedOnlinePeers);
            renderSavedPeers(cachedSavedPeers);
        } catch (_) {}
    }

    function renderOnlinePeers(peers) {
        if (!els.onlinePeersList || !els.onlinePeersCount) return;
        els.onlinePeersCount.textContent = String(peers.length);
        els.onlinePeersList.innerHTML = '';

        if (peers.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'p2p-empty-list';
            empty.textContent = 'Belum ada peer lain yang online dalam 1 menit terakhir.';
            els.onlinePeersList.appendChild(empty);
            return;
        }

        peers.forEach((item) => {
            const row = document.createElement('div');
            row.className = 'p2p-peer-item';

            const info = document.createElement('div');
            info.className = 'p2p-peer-info';

            const nameRow = document.createElement('div');
            nameRow.className = 'p2p-peer-name';

            const nameSpan = document.createElement('span');
            nameSpan.textContent = item.name || 'Mahasiswa USU';
            nameRow.appendChild(nameSpan);

            const statusTag = document.createElement('span');
            statusTag.className = `p2p-tag ${item.status === 'available' ? 'available' : 'busy'}`;
            statusTag.textContent = item.status === 'available' ? 'Tersedia' : 'Sibuk';
            nameRow.appendChild(statusTag);

            if (item.relationship_status === 'accepted') {
                const friendTag = document.createElement('span');
                friendTag.className = 'p2p-tag saved';
                friendTag.textContent = '✓ Teman';
                nameRow.appendChild(friendTag);
            } else if (item.relationship_status === 'pending_sent') {
                const pendingTag = document.createElement('span');
                pendingTag.className = 'p2p-tag busy';
                pendingTag.textContent = 'Menunggu Verifikasi';
                nameRow.appendChild(pendingTag);
            }

            const sub = document.createElement('div');
            sub.className = 'p2p-peer-sub';
            const metaParts = [item.faculty, item.nim || item.peer_id].filter(Boolean);
            sub.textContent = metaParts.join(' · ');

            info.appendChild(nameRow);
            info.appendChild(sub);

            const actions = document.createElement('div');
            actions.className = 'p2p-peer-actions';

            if (!item.relationship_status || item.relationship_status === 'none') {
                const btnAdd = document.createElement('button');
                btnAdd.type = 'button';
                btnAdd.className = 'outline-btn';
                btnAdd.textContent = '+ Add Friend';
                btnAdd.addEventListener('click', () => sendFriendRequestByNim(item.nim || item.peer_id, btnAdd));
                actions.appendChild(btnAdd);
            } else if (item.relationship_status === 'pending_received') {
                const btnAcc = document.createElement('button');
                btnAcc.type = 'button';
                btnAcc.className = 'secondary-btn';
                btnAcc.textContent = '✓ Terima';
                btnAcc.addEventListener('click', () => acceptIncomingFriendRequest(item.friendship_id, item.nim || item.peer_id, btnAcc));
                actions.appendChild(btnAcc);
            }

            const btnConnect = document.createElement('button');
            btnConnect.type = 'button';
            btnConnect.className = 'primary';
            btnConnect.textContent = 'Hubungkan';
            btnConnect.disabled = !myPeerId || item.status !== 'available' || isConnecting || currentState === 'connected';
            btnConnect.addEventListener('click', () => connectDirectlyToPeer(item.peer_id, item));
            actions.appendChild(btnConnect);

            row.appendChild(info);
            row.appendChild(actions);
            els.onlinePeersList.appendChild(row);
        });
    }

    function renderSavedPeers(savedPeers) {
        if (!els.savedPeersList || !els.savedPeersCount) return;
        els.savedPeersCount.textContent = String(savedPeers.length);
        els.savedPeersList.innerHTML = '';

        if (savedPeers.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'p2p-empty-list';
            empty.textContent = 'Belum ada teman terverifikasi. Kirim permintaan pertemanan atau kelola di halaman Teman.';
            els.savedPeersList.appendChild(empty);
            return;
        }

        savedPeers.forEach((item) => {
            const row = document.createElement('div');
            row.className = 'p2p-peer-item';

            const info = document.createElement('div');
            info.className = 'p2p-peer-info';

            const nameRow = document.createElement('div');
            nameRow.className = 'p2p-peer-name';

            const nameSpan = document.createElement('span');
            nameSpan.textContent = item.name || 'Mahasiswa USU';
            nameRow.appendChild(nameSpan);

            const statusTag = document.createElement('span');
            if (item.is_online) {
                statusTag.className = `p2p-tag ${item.status === 'available' ? 'available' : 'busy'}`;
                statusTag.textContent = item.status === 'available' ? 'Online' : 'Online · Sibuk';
            } else {
                statusTag.className = 'p2p-tag offline';
                statusTag.textContent = 'Offline';
            }
            nameRow.appendChild(statusTag);

            const sub = document.createElement('div');
            sub.className = 'p2p-peer-sub';
            const metaParts = [item.faculty, item.nim].filter(Boolean);
            sub.textContent = metaParts.join(' · ') || 'Mahasiswa USU';

            info.appendChild(nameRow);
            info.appendChild(sub);

            const actions = document.createElement('div');
            actions.className = 'p2p-peer-actions';

            if (item.nim) {
                const chatLink = document.createElement('a');
                chatLink.className = 'secondary-btn';
                chatLink.style.minHeight = '32px';
                chatLink.style.padding = '0 10px';
                chatLink.style.fontSize = '10px';
                chatLink.href = `${config.urls.messages}?friend=${encodeURIComponent(item.nim)}`;
                chatLink.textContent = '💬 Chat';
                actions.appendChild(chatLink);
            }

            if (item.is_online && item.peer_id && item.status === 'available') {
                const btnConnect = document.createElement('button');
                btnConnect.type = 'button';
                btnConnect.className = 'primary';
                btnConnect.textContent = 'Call';
                btnConnect.disabled = !myPeerId || isConnecting || currentState === 'connected';
                btnConnect.addEventListener('click', () => connectDirectlyToPeer(item.peer_id, item));
                actions.appendChild(btnConnect);
            }

            row.appendChild(info);
            row.appendChild(actions);
            els.savedPeersList.appendChild(row);
        });
    }

    async function handleAddPeerSubmit(event) {
        event.preventDefault();
        if (!els.addPeerInput || !els.btnAddPeer) return;

        const identifier = els.addPeerInput.value.trim();
        if (!identifier) {
            showAddPeerFeedback('Masukkan NIM atau nama pengguna terlebih dahulu.', true);
            return;
        }

        els.btnAddPeer.disabled = true;
        els.btnAddPeer.textContent = 'Mengirim...';
        showAddPeerFeedback('', false);

        try {
            const res = await apiRequest(config.urls.friendRequest, {
                method: 'POST',
                body: { identifier, nim: identifier },
            });

            if (res.ok && res.data?.ok) {
                els.addPeerInput.value = '';
                showAddPeerFeedback(res.data.message || 'Permintaan pertemanan dikirim.', false);
                showNotification(res.data.message || 'Permintaan pertemanan dikirim.', 'success');
                await fetchPeers();
            } else {
                showAddPeerFeedback(res.data?.message || 'Gagal mengirim permintaan pertemanan.', true);
            }
        } catch (_) {
            showAddPeerFeedback('Terjadi kesalahan jaringan saat mengirim permintaan pertemanan.', true);
        } finally {
            els.btnAddPeer.disabled = false;
            els.btnAddPeer.textContent = '+ Add Friend';
        }
    }

    function showAddPeerFeedback(message, isError) {
        if (!els.addPeerFeedback) return;
        if (!message) {
            els.addPeerFeedback.classList.add('p2p-hidden');
            els.addPeerFeedback.textContent = '';
            return;
        }
        els.addPeerFeedback.textContent = message;
        els.addPeerFeedback.className = `p2p-form-feedback ${isError ? 'error' : 'success'}`;
    }

    async function sendFriendRequestByNim(targetNim, buttonEl = null) {
        if (!targetNim) return;
        const originalText = buttonEl ? buttonEl.textContent : '';
        if (buttonEl) {
            buttonEl.disabled = true;
            buttonEl.textContent = 'Mengirim...';
        }

        try {
            const res = await apiRequest(config.urls.friendRequest, {
                method: 'POST',
                body: { nim: targetNim },
            });

            if (res.ok && res.data?.ok) {
                const relStatus = res.data.relationship_status || 'pending_sent';
                showNotification(res.data.message || 'Permintaan pertemanan dikirim.', 'success');

                if (remotePeerInfo && (remotePeerInfo.nim === targetNim || remotePeerInfo.peer_id === targetNim)) {
                    remotePeerInfo.relationship_status = relStatus;
                    remotePeerInfo.friendship_id = res.data.friendship_id || null;
                    updateConnectedFriendButton();
                }

                if (buttonEl && buttonEl !== els.btnAddFriendConnected) {
                    buttonEl.textContent = relStatus === 'accepted' ? '✓ Berteman' : 'Menunggu Verifikasi';
                    buttonEl.disabled = true;
                }

                fetchPeers();
            } else {
                showNotification(res.data?.message || 'Gagal mengirim permintaan pertemanan.', 'error');
                if (buttonEl) {
                    buttonEl.disabled = false;
                    buttonEl.textContent = originalText;
                }
            }
        } catch (_) {
            showNotification('Gagal menghubungi server saat mengirim permintaan pertemanan.', 'error');
            if (buttonEl) {
                buttonEl.disabled = false;
                buttonEl.textContent = originalText;
            }
        }
    }

    async function acceptIncomingFriendRequest(friendshipId, targetNim, buttonEl = null) {
        if (buttonEl) {
            buttonEl.disabled = true;
            buttonEl.textContent = 'Memproses...';
        }

        try {
            const res = await apiRequest(config.urls.friendRespond, {
                method: 'POST',
                body: {
                    friendship_id: friendshipId || undefined,
                    nim: targetNim || undefined,
                    status: 'accepted',
                },
            });

            if (res.ok && res.data?.ok) {
                showNotification(res.data.message || 'Permintaan pertemanan diterima!', 'success');
                if (remotePeerInfo && (remotePeerInfo.nim === targetNim || remotePeerInfo.peer_id === targetNim)) {
                    remotePeerInfo.relationship_status = 'accepted';
                    updateConnectedFriendButton();
                }
                fetchPeers();
            } else {
                showNotification(res.data?.message || 'Gagal memproses permintaan pertemanan.', 'error');
                if (buttonEl) {
                    buttonEl.disabled = false;
                    buttonEl.textContent = '✓ Terima';
                }
            }
        } catch (_) {
            showNotification('Gangguan jaringan saat memverifikasi pertemanan.', 'error');
            if (buttonEl) {
                buttonEl.disabled = false;
                buttonEl.textContent = '✓ Terima';
            }
        }
    }

    async function checkRemoteFriendshipStatus(remoteNim) {
        if (!remoteNim) {
            updateConnectedFriendButton();
            return;
        }

        try {
            const url = `${config.urls.usersSearch}?q=${encodeURIComponent(remoteNim)}`;
            const res = await apiRequest(url, { method: 'GET' });
            if (!res.ok || !Array.isArray(res.data?.users)) return;

            const exact = res.data.users.find(
                (u) => String(u.nim || '').toLowerCase() === String(remoteNim).toLowerCase()
            );

            if (exact && remotePeerInfo && (remotePeerInfo.peer_id === remoteNim || remotePeerInfo.nim === remoteNim)) {
                remotePeerInfo.user_id = exact.user_id || remotePeerInfo.user_id;
                remotePeerInfo.nim = exact.nim || remoteNim;
                remotePeerInfo.relationship_status = exact.relationship_status || 'none';
                remotePeerInfo.friendship_id = exact.friendship_id || null;
                if (!remotePeerInfo.faculty && exact.faculty) {
                    remotePeerInfo.faculty = exact.faculty;
                }
                updateConnectedPeerHeader();
            }
        } catch (_) {}
    }

    function updateConnectedFriendButton() {
        const btn = els.btnAddFriendConnected;
        if (!btn) return;

        const remoteNim = remotePeerInfo?.nim || remotePeerInfo?.peer_id || currentConn?.peer || '';
        const relStatus = remotePeerInfo?.relationship_status || 'none';

        if (!remoteNim) {
            btn.disabled = true;
            btn.className = 'secondary-btn';
            btn.textContent = '+ Add Friend';
            return;
        }

        if (relStatus === 'accepted') {
            btn.disabled = true;
            btn.className = 'secondary-btn';
            btn.textContent = '✓ Berteman';
        } else if (relStatus === 'pending_sent') {
            btn.disabled = true;
            btn.className = 'secondary-btn';
            btn.textContent = 'Menunggu Verifikasi';
        } else if (relStatus === 'pending_received') {
            btn.disabled = false;
            btn.className = 'primary';
            btn.textContent = '✓ Terima Pertemanan';
        } else {
            btn.disabled = false;
            btn.className = 'primary';
            btn.textContent = '+ Add Friend';
        }
    }

    // -------------------------------------------------------------------------
    // 4. PeerJS Initialization (Using NIM as Peer ID + unavailable-id Handling)
    // -------------------------------------------------------------------------

    function initPeerJS() {
        if (typeof window.Peer !== 'function') {
            setPeerBadge('offline', 'PeerJS gagal dimuat');
            showNotification('Library PeerJS gagal dimuat dari CDN. Periksa koneksi internet Anda.', 'error', 0);
            return;
        }

        if (!config.userNim) {
            setPeerBadge('offline', 'NIM Belum Diatur');
            if (els.myPeerId) els.myPeerId.textContent = 'NIM tidak ditemukan';
            showNotification(
                'NIM belum tersedia pada profil akun Anda. Silakan lengkapi NIM di halaman Profil Saya terlebih dahulu.',
                'error',
                0
            );
            return;
        }

        setPeerBadge('connecting', 'Menghubungkan PeerJS...');
        if (els.myPeerId) els.myPeerId.textContent = config.userNim;

        const peerOptions = config.iceServers.length > 0
            ? { config: { iceServers: config.iceServers } }
            : undefined;

        peer = peerOptions
            ? new window.Peer(config.userNim, peerOptions)
            : new window.Peer(config.userNim);

        peer.on('open', async (id) => {
            myPeerId = id;
            unavailableIdRetryCount = 0;

            if (els.myPeerId) els.myPeerId.textContent = id;
            if (els.btnCopyPeerId) els.btnCopyPeerId.disabled = false;
            if (els.btnRandomMatch) els.btnRandomMatch.disabled = false;
            if (els.matchStatus) els.matchStatus.textContent = 'PeerJS terhubung dengan NIM kamu. Siap memulai koneksi P2P!';

            setPeerBadge('online', 'PeerJS Online');

            await registerPeerOnServer(id);
            startBackendHeartbeat();
            await fetchPeers();

            if (peersRefreshInterval) clearInterval(peersRefreshInterval);
            peersRefreshInterval = setInterval(() => {
                if (currentState === 'lobby') {
                    fetchPeers();
                }
            }, PEERS_REFRESH_INTERVAL_MS);
        });

        peer.on('connection', (incomingConn) => {
            handleIncomingDataConnection(incomingConn);
        });

        peer.on('call', (incomingCall) => {
            handleIncomingMediaCall(incomingCall);
        });

        peer.on('disconnected', () => {
            setPeerBadge('connecting', 'Menghubungkan ulang...');
            if (peer && !peer.destroyed) {
                try {
                    peer.reconnect();
                } catch (_) {}
            }
        });

        peer.on('error', (err) => {
            const errType = err?.type || 'unknown';

            // Spec 1: Tangani unavailable-id khusus jika akun/NIM sedang aktif di tab lain
            if (errType === 'unavailable-id') {
                // Beri 1 kesempatan retry singkat (1 detik) untuk transisi perpindahan halaman dari /messages -> /matching
                if (!myPeerId && unavailableIdRetryCount < 1) {
                    unavailableIdRetryCount += 1;
                    setPeerBadge('connecting', 'Mengecek sesi NIM...');
                    try {
                        peer.destroy();
                    } catch (_) {}
                    setTimeout(() => {
                        initPeerJS();
                    }, 1000);
                    return;
                }

                myPeerId = null;
                setPeerBadge('offline', 'NIM Aktif di Tab Lain');
                if (els.btnRandomMatch) els.btnRandomMatch.disabled = true;
                if (els.matchStatus) {
                    els.matchStatus.textContent = 'Akun ini sedang aktif di tab atau perangkat lain.';
                }
                showNotification(
                    `Peringatan: Akun dengan NIM ${config.userNim} sedang aktif di tab atau perangkat lain. Tutup tab lain terlebih dahulu lalu muat ulang halaman ini.`,
                    'warning',
                    0
                );
                return;
            }

            if (errType === 'peer-unavailable') {
                if (isConnecting || pendingTargetPeerId) {
                    clearGhostWatchdog();
                    clearSearchTimers();
                    closeConnectionsSilently();
                    stopLocalStream();
                    isConnecting = false;
                    pendingTargetPeerId = null;
                    switchUIState('lobby');
                    showNotification('Peer tujuan tidak tersedia atau sudah offline.', 'warning');
                    fetchPeers();
                }
                return;
            }

            if (errType === 'network' || errType === 'server-error' || errType === 'socket-error') {
                setPeerBadge('offline', 'Gangguan Signaling');
                showNotification('Koneksi ke server signaling PeerJS terganggu. Mencoba menghubungkan ulang...', 'warning');
                return;
            }

            if (errType === 'disconnected') {
                setPeerBadge('connecting', 'Terputus sementara');
                return;
            }

            showNotification(`Terjadi kendala PeerJS (${errType}).`, 'error');
        });
    }

    // -------------------------------------------------------------------------
    // 5. Random Match Search (Poll 3s, Max Timeout 15s)
    // -------------------------------------------------------------------------

    function clearSearchTimers() {
        if (searchPollInterval) {
            clearInterval(searchPollInterval);
            searchPollInterval = null;
        }
        if (searchTimeoutTimer) {
            clearTimeout(searchTimeoutTimer);
            searchTimeoutTimer = null;
        }
        if (searchCountdownInterval) {
            clearInterval(searchCountdownInterval);
            searchCountdownInterval = null;
        }
        isPollingMatch = false;
    }

    async function startRandomSearch(excludePeerId = null, customStatusText = null) {
        if (!myPeerId || !peer) {
            showNotification('Peer ID belum siap. Tunggu beberapa saat lalu coba lagi.', 'warning');
            return;
        }
        if (currentConn && currentConn.open) {
            return;
        }

        clearSearchTimers();
        clearGhostWatchdog();

        const myToken = ++searchSessionToken;
        let remainingSeconds = Math.ceil(SEARCH_MAX_TIMEOUT_MS / 1000);

        if (els.searchingStatus) {
            els.searchingStatus.textContent = customStatusText || 'Mencari peer yang tersedia...';
        }
        if (els.searchingCountdown) {
            els.searchingCountdown.textContent = String(remainingSeconds);
        }

        switchUIState('searching');

        // Ambil stream lokal secara aman untuk preview kamera di #searching-state
        await getSafeLocalStream();

        if (myToken !== searchSessionToken || currentState !== 'searching') {
            if (currentState === 'lobby') {
                stopLocalStream();
            }
            return;
        }

        attachLocalStreamToElement(els.previewVideo, els.previewFallback, els.previewFallbackText);

        searchCountdownInterval = setInterval(() => {
            remainingSeconds = Math.max(0, remainingSeconds - 1);
            if (els.searchingCountdown) {
                els.searchingCountdown.textContent = String(remainingSeconds);
            }
        }, 1000);

        searchTimeoutTimer = setTimeout(() => {
            if (myToken !== searchSessionToken || currentState !== 'searching') return;
            cancelSearch(
                'Belum ada peer yang tersedia dalam 15 detik. Pencarian dihentikan dan kamera dimatikan.',
                'warning'
            );
        }, SEARCH_MAX_TIMEOUT_MS);

        const pollOnce = async () => {
            if (myToken !== searchSessionToken || currentState !== 'searching' || isConnecting || isPollingMatch) {
                return;
            }
            isPollingMatch = true;
            try {
                const queryUrl = excludePeerId
                    ? `${config.urls.randomMatch}?exclude_peer_id=${encodeURIComponent(excludePeerId)}`
                    : config.urls.randomMatch;

                const res = await apiRequest(queryUrl, { method: 'GET' });
                if (myToken !== searchSessionToken || currentState !== 'searching') {
                    return;
                }

                if (res.ok && res.data?.matched && res.data?.peer_id && res.data.peer_id !== myPeerId) {
                    clearSearchTimers();
                    if (els.searchingStatus) {
                        els.searchingStatus.textContent = 'Peer ditemukan! Membangun koneksi P2P...';
                    }
                    await initiateOutgoingConnection(res.data.peer_id, res.data.peer || null);
                }
            } catch (_) {
                // Retry on next 3-second poll
            } finally {
                isPollingMatch = false;
            }
        };

        pollOnce();
        searchPollInterval = setInterval(pollOnce, SEARCH_POLL_INTERVAL_MS);
    }

    function cancelSearch(message = 'Pencarian dibatalkan.', notifType = 'info') {
        searchSessionToken += 1;
        isSkippedByRemote = false;
        clearSearchTimers();
        clearGhostWatchdog();
        closeConnectionsSilently();
        isConnecting = false;
        pendingTargetPeerId = null;

        stopLocalStream();
        switchUIState('lobby');
        if (message) {
            showNotification(message, notifType);
        }
        fetchPeers();
    }

    // -------------------------------------------------------------------------
    // 6. Outgoing & Incoming Connection + Ghost Peer Watchdog (6s)
    // -------------------------------------------------------------------------

    function clearGhostWatchdog() {
        if (ghostWatchdogTimer) {
            clearTimeout(ghostWatchdogTimer);
            ghostWatchdogTimer = null;
        }
    }

    async function connectDirectlyToPeer(targetPeerId, peerInfo = null) {
        if (!myPeerId || !peer) {
            showNotification('Peer ID kamu belum siap.', 'warning');
            return;
        }
        if (targetPeerId === myPeerId) {
            showNotification('Tidak bisa terhubung ke Peer ID milik sendiri.', 'warning');
            return;
        }
        if (isConnecting || currentState === 'connected') {
            showNotification('Kamu sedang dalam proses koneksi atau panggilan aktif.', 'warning');
            return;
        }

        clearSearchTimers();
        const myToken = ++searchSessionToken;
        let remainingSeconds = Math.ceil(GHOST_WATCHDOG_MS / 1000);

        if (els.searchingStatus) {
            els.searchingStatus.textContent = `Menghubungi ${peerInfo?.name || targetPeerId}...`;
        }
        if (els.searchingCountdown) {
            els.searchingCountdown.textContent = String(remainingSeconds);
        }

        switchUIState('searching');
        await getSafeLocalStream();

        if (myToken !== searchSessionToken || currentState !== 'searching') {
            if (currentState === 'lobby') {
                stopLocalStream();
            }
            return;
        }

        attachLocalStreamToElement(els.previewVideo, els.previewFallback, els.previewFallbackText);

        searchCountdownInterval = setInterval(() => {
            remainingSeconds = Math.max(0, remainingSeconds - 1);
            if (els.searchingCountdown) {
                els.searchingCountdown.textContent = String(remainingSeconds);
            }
        }, 1000);

        await initiateOutgoingConnection(targetPeerId, peerInfo);
    }

    async function initiateOutgoingConnection(targetPeerId, peerInfo = null) {
        if (!peer || !targetPeerId || targetPeerId === myPeerId) {
            return;
        }

        clearGhostWatchdog();
        isConnecting = true;
        isSkippedByRemote = false;
        pendingTargetPeerId = targetPeerId;

        const knownPeer = findKnownPeerByPeerId(targetPeerId);
        remotePeerInfo = {
            peer_id: targetPeerId,
            user_id: peerInfo?.user_id || knownPeer?.user_id || null,
            name: peerInfo?.name || knownPeer?.name || 'Mahasiswa USU',
            nim: peerInfo?.nim || knownPeer?.nim || targetPeerId,
            faculty: peerInfo?.faculty || knownPeer?.faculty || '',
            relationship_status: peerInfo?.relationship_status || knownPeer?.relationship_status || 'none',
            friendship_id: peerInfo?.friendship_id || knownPeer?.friendship_id || null,
        };

        let conn;
        try {
            conn = peer.connect(targetPeerId, {
                reliable: true,
                metadata: buildLocalMetadata(),
            });
        } catch (_) {
            isConnecting = false;
            pendingTargetPeerId = null;
            stopLocalStream();
            switchUIState('lobby');
            showNotification('Gagal membuka koneksi DataChannel ke peer tujuan.', 'error');
            return;
        }

        currentConn = conn;

        // Ghost Peer Watchdog (6 detik)
        ghostWatchdogTimer = setTimeout(() => {
            if (conn !== currentConn) return;
            if (!conn.open) {
                clearGhostWatchdog();
                clearSearchTimers();
                closeConnectionsSilently();
                stopLocalStream();
                isConnecting = false;
                pendingTargetPeerId = null;
                switchUIState('lobby');
                showNotification(
                    'Peer tidak merespons dalam 6 detik (Ghost Peer / Offline). Koneksi dibatalkan.',
                    'warning'
                );
                fetchPeers();
            }
        }, GHOST_WATCHDOG_MS);

        setupDataConnectionHandlers(conn, true);
    }

    function handleIncomingDataConnection(incomingConn) {
        const remoteId = incomingConn.peer;

        // Tolak jika sudah terhubung dengan peer lain
        if (currentState === 'connected' && currentConn && currentConn.open && currentConn.peer !== remoteId) {
            incomingConn.on('open', () => {
                try {
                    incomingConn.send({ type: 'busy' });
                } catch (_) {}
                setTimeout(() => {
                    try {
                        incomingConn.close();
                    } catch (_) {}
                }, 80);
            });
            return;
        }

        // Glare tie-breaker saat kedua pihak saling memanggil bersamaan
        if (isConnecting && pendingTargetPeerId === remoteId && currentConn && currentConn !== incomingConn) {
            if (myPeerId && myPeerId < remoteId) {
                incomingConn.on('open', () => {
                    try {
                        incomingConn.close();
                    } catch (_) {}
                });
                return;
            }
            clearGhostWatchdog();
            const outgoing = currentConn;
            currentConn = null;
            try {
                outgoing.close();
            } catch (_) {}
        }

        searchSessionToken += 1;
        clearSearchTimers();
        clearGhostWatchdog();

        isConnecting = true;
        isSkippedByRemote = false;
        pendingTargetPeerId = remoteId;
        currentConn = incomingConn;

        const meta = incomingConn.metadata || {};
        const knownPeer = findKnownPeerByPeerId(remoteId);
        remotePeerInfo = {
            peer_id: remoteId,
            user_id: meta.userId || knownPeer?.user_id || null,
            name: meta.name || knownPeer?.name || 'Mahasiswa USU',
            nim: meta.peerNim || meta.nim || knownPeer?.nim || remoteId,
            displayNim: meta.nim || '',
            faculty: meta.faculty || knownPeer?.faculty || '',
            relationship_status: knownPeer?.relationship_status || 'none',
            friendship_id: knownPeer?.friendship_id || null,
        };

        ghostWatchdogTimer = setTimeout(() => {
            if (incomingConn !== currentConn) return;
            if (!incomingConn.open) {
                clearGhostWatchdog();
                closeConnectionsSilently();
                stopLocalStream();
                isConnecting = false;
                pendingTargetPeerId = null;
                switchUIState('lobby');
                showNotification('Koneksi masuk tidak dapat diselesaikan (timeout 6 detik).', 'warning');
                fetchPeers();
            }
        }, GHOST_WATCHDOG_MS);

        setupDataConnectionHandlers(incomingConn, false);
    }

    function setupDataConnectionHandlers(conn, isInitiator) {
        conn.on('open', async () => {
            if (conn !== currentConn) return;

            clearGhostWatchdog();
            clearSearchTimers();
            isConnecting = false;
            isSkippedByRemote = false;
            pendingTargetPeerId = null;

            if (!localStream && mediaMode === 'none') {
                await getSafeLocalStream();
            }

            if (conn !== currentConn || !conn.open) {
                if (currentState === 'lobby') stopLocalStream();
                return;
            }

            clearChat();
            updateConnectedPeerHeader();
            switchUIState('connected');

            // Cek status pertemanan dengan NIM lawan secara real-time
            checkRemoteFriendshipStatus(remotePeerInfo?.nim || conn.peer);

            appendSystemMessage('Terhubung secara Peer-to-Peer. Pesan dan file dikirim langsung tanpa disimpan di server.');

            try {
                conn.send({
                    type: 'meta',
                    user: buildLocalMetadata(),
                    hasMedia: Boolean(localStream),
                });
            } catch (_) {}

            startDataChannelWatchdog();

            if (isInitiator && localStream && !currentCall) {
                initiateMediaCall(conn.peer);
            }
        });

        conn.on('data', (data) => {
            if (conn !== currentConn) return;
            lastRemoteActivityAt = Date.now();
            handleIncomingDataPayload(conn, data);
        });

        conn.on('close', () => {
            if (conn !== currentConn) return;
            if (isSkippedByRemote) return;

            if (isConnecting) {
                clearGhostWatchdog();
                clearSearchTimers();
                closeConnectionsSilently();
                stopLocalStream();
                isConnecting = false;
                pendingTargetPeerId = null;
                switchUIState('lobby');
                showNotification('Peer menutup koneksi sebelum tersambung.', 'warning');
                fetchPeers();
                return;
            }

            handleRemoteDisconnect('Lawan bicara telah memutus koneksi.');
        });

        conn.on('error', () => {
            if (conn !== currentConn) return;
            if (isSkippedByRemote) return;

            if (isConnecting) {
                clearGhostWatchdog();
                clearSearchTimers();
                closeConnectionsSilently();
                stopLocalStream();
                isConnecting = false;
                pendingTargetPeerId = null;
                switchUIState('lobby');
                showNotification('Gagal tersambung ke peer tujuan.', 'error');
                fetchPeers();
                return;
            }

            handleRemoteDisconnect('Terjadi kesalahan pada koneksi P2P dengan lawan bicara.');
        });
    }

    function initiateMediaCall(targetPeerId) {
        if (!peer || !localStream || !targetPeerId) return;

        try {
            const call = peer.call(targetPeerId, localStream);
            if (!call) return;
            currentCall = call;
            setupMediaCallHandlers(call);
        } catch (_) {
            appendSystemMessage('Panggilan video/audio gagal dimulai. Kamu tetap dapat menggunakan chat teks & file.');
        }
    }

    async function handleIncomingMediaCall(incomingCall) {
        const remoteId = incomingCall.peer;

        if (currentState === 'connected' && currentConn && currentConn.open && currentConn.peer !== remoteId) {
            try {
                incomingCall.close();
            } catch (_) {}
            return;
        }

        if (!localStream && mediaMode === 'none') {
            await getSafeLocalStream();
        }

        if (currentConn && currentConn.peer !== remoteId) {
            try {
                incomingCall.close();
            } catch (_) {}
            return;
        }

        currentCall = incomingCall;
        setupMediaCallHandlers(incomingCall);

        try {
            if (localStream) {
                incomingCall.answer(localStream);
            } else {
                incomingCall.answer();
            }
        } catch (_) {}
    }

    function setupMediaCallHandlers(call) {
        call.on('stream', (remoteStream) => {
            if (call !== currentCall) return;
            currentRemoteStream = remoteStream;
            if (currentState === 'connected') {
                attachRemoteStreamToElement(remoteStream);
            }
        });

        call.on('close', () => {
            if (call !== currentCall) return;
            if (isSkippedByRemote) return;
            handleRemoteDisconnect('Panggilan media dengan lawan bicara berakhir.');
        });

        call.on('error', () => {
            if (call !== currentCall) return;
            if (isSkippedByRemote) return;
            handleRemoteDisconnect('Terjadi gangguan pada koneksi media lawan bicara.');
        });
    }

    // -------------------------------------------------------------------------
    // 7. Sudden Disconnect Watchdog (Ping 3s, Timeout > 7s)
    // -------------------------------------------------------------------------

    function startDataChannelWatchdog() {
        stopDataChannelWatchdog();
        lastRemoteActivityAt = Date.now();

        dcPingInterval = setInterval(() => {
            if (currentState !== 'connected' || !currentConn || !currentConn.open) {
                return;
            }
            try {
                currentConn.send({ type: 'ping', ts: Date.now() });
            } catch (_) {
                handleRemoteDisconnect('Gagal mengirim sinyal ping ke lawan bicara. Koneksi terputus.');
            }
        }, DC_PING_INTERVAL_MS);

        dcLivenessInterval = setInterval(() => {
            if (currentState !== 'connected') {
                stopDataChannelWatchdog();
                return;
            }
            const elapsed = Date.now() - lastRemoteActivityAt;
            if (elapsed > DC_TIMEOUT_MS) {
                handleRemoteDisconnect(
                    'Lawan bicara terputus secara mendadak (tidak ada respons lebih dari 7 detik).'
                );
            }
        }, 1000);
    }

    function stopDataChannelWatchdog() {
        if (dcPingInterval) {
            clearInterval(dcPingInterval);
            dcPingInterval = null;
        }
        if (dcLivenessInterval) {
            clearInterval(dcLivenessInterval);
            dcLivenessInterval = null;
        }
    }

    function closeConnectionsSilently(delayCloseMs = 0) {
        const connToClose = currentConn;
        const callToClose = currentCall;

        currentConn = null;
        currentCall = null;
        currentRemoteStream = null;

        const doClose = () => {
            if (callToClose) {
                try {
                    callToClose.close();
                } catch (_) {}
            }
            if (connToClose) {
                try {
                    connToClose.close();
                } catch (_) {}
            }
        };

        if (delayCloseMs > 0) {
            setTimeout(doClose, delayCloseMs);
        } else {
            doClose();
        }
    }

    function handleRemoteDisconnect(reason = 'Koneksi dengan lawan bicara terputus.') {
        if (isSkippedByRemote) {
            return;
        }
        if (currentState !== 'connected' && !currentConn && !currentCall) {
            return;
        }

        clearGhostWatchdog();
        clearSearchTimers();
        stopDataChannelWatchdog();

        closeConnectionsSilently();
        stopLocalStream();
        clearChat();

        isConnecting = false;
        isSkippedByRemote = false;
        pendingTargetPeerId = null;
        remotePeerInfo = null;

        if (els.remoteVideo) els.remoteVideo.srcObject = null;
        if (els.localVideo) els.localVideo.srcObject = null;

        switchUIState('lobby');
        showNotification(reason, 'warning');
        fetchPeers();
    }

    // -------------------------------------------------------------------------
    // 8. Connected Controls: End Call & Next Peer (Spec 5: Auto-Requeue)
    // -------------------------------------------------------------------------

    function endCall() {
        isSkippedByRemote = false;

        if (currentConn && currentConn.open) {
            try {
                currentConn.send({ type: 'bye' });
            } catch (_) {}
        }

        clearGhostWatchdog();
        clearSearchTimers();
        stopDataChannelWatchdog();

        closeConnectionsSilently(100);
        stopLocalStream();
        clearChat();

        isConnecting = false;
        pendingTargetPeerId = null;
        remotePeerInfo = null;

        switchUIState('lobby');
        showNotification('Panggilan telah diakhiri.', 'info');
        fetchPeers();
    }

    function nextPeer() {
        const previousPeerId = currentConn ? currentConn.peer : null;

        // Spec 5: Kirim sinyal { type: 'skipped' } dulu sebelum menutup currentConn & currentCall
        if (currentConn && currentConn.open) {
            try {
                currentConn.send({ type: 'skipped' });
            } catch (_) {}
        }

        clearGhostWatchdog();
        clearSearchTimers();
        stopDataChannelWatchdog();

        // Null-kan ref segera agar event close tidak memicu handleRemoteDisconnect,
        // lalu tutup koneksi fisik setelah 150ms agar paket 'skipped' terkirim utuh.
        closeConnectionsSilently(150);
        clearChat();

        isConnecting = false;
        isSkippedByRemote = false;
        pendingTargetPeerId = null;
        remotePeerInfo = null;

        if (els.remoteVideo) els.remoteVideo.srcObject = null;

        // Langsung masuk antrean pencarian berikutnya
        startRandomSearch(previousPeerId);
    }

    function handleSkippedByRemote(skippedPeerId) {
        // Spec 5: Tandai flag isSkippedByRemote = true, tutup koneksi lama, bersihkan chat,
        // tampilkan pesan, dan langsung jalankan startRandomSearch() agar tetap di #searching-state.
        isSkippedByRemote = true;

        clearGhostWatchdog();
        clearSearchTimers();
        stopDataChannelWatchdog();

        closeConnectionsSilently();
        clearChat();

        isConnecting = false;
        pendingTargetPeerId = null;
        remotePeerInfo = null;

        if (els.remoteVideo) els.remoteVideo.srcObject = null;

        const skipMessage = 'Lawan melewati obrolan. Mencari peer berikutnya...';
        showNotification(skipMessage, 'info');

        startRandomSearch(skippedPeerId, skipMessage);
    }

    // -------------------------------------------------------------------------
    // 9. DataChannel Payload Handling
    // -------------------------------------------------------------------------

    function handleIncomingDataPayload(conn, data) {
        if (!data || typeof data !== 'object') {
            if (typeof data === 'string' && data.trim() !== '') {
                appendTextMessage('peer', remotePeerInfo?.name || 'Lawan Bicara', data, Date.now());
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

            case 'skipped':
                handleSkippedByRemote(conn.peer);
                return;

            case 'bye':
                handleRemoteDisconnect('Lawan bicara mengakhiri panggilan.');
                return;

            case 'busy':
                clearGhostWatchdog();
                clearSearchTimers();
                closeConnectionsSilently();
                stopLocalStream();
                isConnecting = false;
                pendingTargetPeerId = null;
                switchUIState('lobby');
                showNotification('Peer tersebut sedang sibuk dalam panggilan lain.', 'warning');
                fetchPeers();
                return;

            case 'meta': {
                const user = data.user || {};
                const knownPeer = findKnownPeerByPeerId(conn.peer);
                const resolvedNim = user.peerNim || user.nim || remotePeerInfo?.nim || knownPeer?.nim || conn.peer;

                remotePeerInfo = {
                    peer_id: conn.peer,
                    user_id: user.userId || remotePeerInfo?.user_id || knownPeer?.user_id || null,
                    name: user.name || remotePeerInfo?.name || knownPeer?.name || 'Mahasiswa USU',
                    nim: resolvedNim,
                    displayNim: user.nim || '',
                    faculty: user.faculty || remotePeerInfo?.faculty || knownPeer?.faculty || '',
                    relationship_status: remotePeerInfo?.relationship_status || knownPeer?.relationship_status || 'none',
                    friendship_id: remotePeerInfo?.friendship_id || knownPeer?.friendship_id || null,
                };
                updateConnectedPeerHeader();
                checkRemoteFriendshipStatus(resolvedNim);

                if (data.hasMedia === false && localStream && !currentCall) {
                    initiateMediaCall(conn.peer);
                }
                return;
            }

            case 'chat': {
                const text = typeof data.text === 'string' ? data.text : '';
                if (text.trim() !== '') {
                    appendTextMessage(
                        'peer',
                        data.senderName || remotePeerInfo?.name || 'Lawan Bicara',
                        text,
                        data.timestamp || Date.now()
                    );
                }
                return;
            }

            case 'file': {
                renderIncomingFileMessage(data);
                return;
            }

            default:
                break;
        }
    }

    function updateConnectedPeerHeader() {
        const displayName = remotePeerInfo?.name || 'Mahasiswa USU';
        const peerId = remotePeerInfo?.peer_id || (currentConn ? currentConn.peer : '');
        const visibleNim = remotePeerInfo?.displayNim || remotePeerInfo?.nim || peerId;

        if (els.remotePeerName) {
            els.remotePeerName.textContent = displayName;
        }
        if (els.remoteVideoLabel) {
            els.remoteVideoLabel.textContent = displayName;
        }
        if (els.remotePeerMeta) {
            const parts = [remotePeerInfo?.faculty, visibleNim ? `NIM: ${visibleNim}` : ''].filter(Boolean);
            els.remotePeerMeta.textContent = parts.join(' · ') || 'Terhubung via PeerJS';
        }
        updateConnectedFriendButton();
    }

    // -------------------------------------------------------------------------
    // 10. Chat Teks & Kirim File via DataChannel (Client-Only)
    // -------------------------------------------------------------------------

    async function handleChatSubmit(event) {
        event.preventDefault();

        if (!currentConn || !currentConn.open) {
            showNotification('Belum terhubung ke peer. Pesan tidak dapat dikirim.', 'warning');
            return;
        }

        const text = (els.chatInput?.value || '').trim();
        const file = els.fileInput?.files?.[0] || null;

        if (!text && !file) {
            return;
        }

        if (text) {
            const payload = {
                type: 'chat',
                text,
                senderName: getLocalDisplayName(),
                timestamp: Date.now(),
            };
            try {
                currentConn.send(payload);
                appendTextMessage('me', 'Kamu', text, payload.timestamp);
                if (els.chatInput) els.chatInput.value = '';
            } catch (_) {
                showNotification('Gagal mengirim pesan teks melalui DataChannel.', 'error');
            }
        }

        if (file) {
            await sendFileViaDataChannel(file);
        }
    }

    async function sendFileViaDataChannel(file) {
        if (!currentConn || !currentConn.open) {
            showNotification('Koneksi terputus sebelum file dikirim.', 'warning');
            return;
        }

        if (file.size > MAX_FILE_SIZE_BYTES) {
            showNotification(
                `Ukuran file terlalu besar (${formatBytes(file.size)}). Batas maksimal transfer P2P adalah ${formatBytes(MAX_FILE_SIZE_BYTES)}.`,
                'warning'
            );
            clearSelectedFile();
            return;
        }

        if (els.btnSendChat) els.btnSendChat.disabled = true;

        try {
            const arrayBuffer = await file.arrayBuffer();
            const fileType = file.type || 'application/octet-stream';
            const payload = {
                type: 'file',
                fileName: file.name,
                fileType,
                fileData: arrayBuffer,
                fileSize: file.size,
                senderName: getLocalDisplayName(),
                timestamp: Date.now(),
            };

            currentConn.send(payload);

            const localBlob = new Blob([arrayBuffer], { type: fileType });
            const localUrl = URL.createObjectURL(localBlob);
            activeObjectUrls.push(localUrl);

            appendFileMessage('me', 'Kamu', {
                fileName: file.name,
                fileType,
                fileSize: file.size,
                objectUrl: localUrl,
                timestamp: payload.timestamp,
            });

            clearSelectedFile();
        } catch (_) {
            showNotification('Gagal membaca atau mengirim file melalui P2P.', 'error');
        } finally {
            if (els.btnSendChat) els.btnSendChat.disabled = false;
        }
    }

    function renderIncomingFileMessage(data) {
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
            appendSystemMessage(`Gagal memproses file masuk: ${fileName}`);
            return;
        }

        const objectUrl = URL.createObjectURL(blob);
        activeObjectUrls.push(objectUrl);

        appendFileMessage('peer', data.senderName || remotePeerInfo?.name || 'Lawan Bicara', {
            fileName,
            fileType,
            fileSize: data.fileSize || blob.size,
            objectUrl,
            timestamp: data.timestamp || Date.now(),
        });
    }

    function appendTextMessage(role, sender, text, timestamp) {
        if (!els.chatBox) return;

        const bubble = document.createElement('div');
        bubble.className = `p2p-msg ${role}`;

        const meta = document.createElement('div');
        meta.className = 'p2p-msg-meta';
        meta.textContent = `${sender} · ${formatTime(timestamp)}`;

        const body = document.createElement('div');
        body.textContent = text;

        bubble.appendChild(meta);
        bubble.appendChild(body);
        els.chatBox.appendChild(bubble);
        els.chatBox.scrollTop = els.chatBox.scrollHeight;
    }

    function appendFileMessage(role, sender, info) {
        if (!els.chatBox) return;

        const bubble = document.createElement('div');
        bubble.className = `p2p-msg ${role}`;

        const meta = document.createElement('div');
        meta.className = 'p2p-msg-meta';
        meta.textContent = `${sender} · ${formatTime(info.timestamp)}`;

        const card = document.createElement('div');
        card.className = 'p2p-file-card';

        if (info.fileType && info.fileType.startsWith('image/')) {
            const img = document.createElement('img');
            img.src = info.objectUrl;
            img.alt = info.fileName;
            img.className = 'p2p-file-preview';
            card.appendChild(img);
        }

        const link = document.createElement('a');
        link.href = info.objectUrl;
        link.download = info.fileName;
        link.className = 'p2p-file-link';
        link.textContent = `📎 ${info.fileName} (${formatBytes(info.fileSize)})`;
        card.appendChild(link);

        bubble.appendChild(meta);
        bubble.appendChild(card);
        els.chatBox.appendChild(bubble);
        els.chatBox.scrollTop = els.chatBox.scrollHeight;
    }

    function appendSystemMessage(text) {
        if (!els.chatBox) return;
        const msg = document.createElement('div');
        msg.className = 'p2p-msg system';
        msg.textContent = text;
        els.chatBox.appendChild(msg);
        els.chatBox.scrollTop = els.chatBox.scrollHeight;
    }

    function clearSelectedFile() {
        if (els.fileInput) els.fileInput.value = '';
        if (els.selectedFileName) els.selectedFileName.textContent = '';
        els.selectedFileBar?.classList.add('p2p-hidden');
    }

    function clearChat() {
        if (els.chatBox) {
            els.chatBox.innerHTML = '';
        }
        if (els.chatInput) {
            els.chatInput.value = '';
        }
        clearSelectedFile();

        while (activeObjectUrls.length > 0) {
            const url = activeObjectUrls.pop();
            try {
                URL.revokeObjectURL(url);
            } catch (_) {}
        }
    }

    // -------------------------------------------------------------------------
    // Helper Lookups
    // -------------------------------------------------------------------------

    function findKnownPeerByPeerId(peerId) {
        return (
            cachedOnlinePeers.find((p) => p.peer_id === peerId || p.nim === peerId) ||
            cachedSavedPeers.find((p) => p.peer_id === peerId || p.nim === peerId) ||
            null
        );
    }

    // -------------------------------------------------------------------------
    // Event Binding & Bootstrapping
    // -------------------------------------------------------------------------

    function bindEvents() {
        els.notificationClose?.addEventListener('click', hideNotification);

        els.btnCopyPeerId?.addEventListener('click', async () => {
            if (!myPeerId) return;
            try {
                await navigator.clipboard.writeText(myPeerId);
                showNotification('NIM / Peer ID berhasil disalin ke clipboard.', 'success', 3000);
            } catch (_) {
                showNotification(`Peer ID (NIM) kamu: ${myPeerId}`, 'info', 4000);
            }
        });

        els.btnRandomMatch?.addEventListener('click', () => startRandomSearch(null));
        els.btnCancelSearch?.addEventListener('click', () => cancelSearch('Pencarian dibatalkan.', 'info'));
        els.btnRefreshPeers?.addEventListener('click', () => fetchPeers());
        els.addPeerForm?.addEventListener('submit', handleAddPeerSubmit);

        els.btnToggleMic?.addEventListener('click', toggleMic);
        els.btnToggleCam?.addEventListener('click', toggleCamera);
        els.btnNextPeer?.addEventListener('click', nextPeer);
        els.btnEndCall?.addEventListener('click', endCall);

        els.btnAddFriendConnected?.addEventListener('click', () => {
            const remoteNim = remotePeerInfo?.nim || remotePeerInfo?.peer_id || currentConn?.peer;
            if (!remoteNim) return;

            if (remotePeerInfo?.relationship_status === 'pending_received') {
                acceptIncomingFriendRequest(remotePeerInfo.friendship_id, remoteNim, els.btnAddFriendConnected);
            } else {
                sendFriendRequestByNim(remoteNim, els.btnAddFriendConnected);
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
            els.selectedFileBar?.classList.remove('p2p-hidden');
        });

        els.btnClearFile?.addEventListener('click', clearSelectedFile);
        els.chatForm?.addEventListener('submit', handleChatSubmit);

        window.addEventListener('beforeunload', () => {
            if (currentConn && currentConn.open) {
                try {
                    currentConn.send({ type: 'bye' });
                } catch (_) {}
            }
            sendBeaconRemove();
            if (peer && !peer.destroyed) {
                try {
                    peer.destroy();
                } catch (_) {}
            }
        });
    }

    // Expose core API for diagnostics / verification
    window.USUCommP2P = {
        switchUIState,
        getSafeLocalStream,
        startRandomSearch,
        handleRemoteDisconnect,
        checkRemoteFriendshipStatus,
        getState: () => ({
            currentState,
            myPeerId,
            mediaMode,
            isSkippedByRemote,
            isConnected: Boolean(currentConn && currentConn.open),
        }),
    };

    document.addEventListener('DOMContentLoaded', () => {
        bindEvents();
        switchUIState('lobby');
        initPeerJS();
    });
})();
