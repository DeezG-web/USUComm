/**
 * USUComm Friends Page Logic (Search Users, Friend Request Verification, Verified Friends Directory)
 */
(function () {
    'use strict';

    const REFRESH_INTERVAL_MS = 15000;

    const appRoot = document.getElementById('p2p-friends-app');
    if (!appRoot) {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const urls = {
        usersSearch: appRoot.dataset.urlUsersSearch || '/p2p/users/search',
        friendRequest: appRoot.dataset.urlFriendRequest || '/p2p/friend-request',
        friends: appRoot.dataset.urlFriends || '/p2p/friends',
        friendRespond: appRoot.dataset.urlFriendRespond || '/p2p/friend-respond',
        messages: appRoot.dataset.urlMessages || '/messages',
    };

    const els = {
        notification: document.getElementById('friends-notification'),
        notificationText: document.getElementById('friends-notification-text'),
        notificationClose: document.getElementById('friends-notification-close'),

        searchForm: document.getElementById('friends-search-form'),
        searchInput: document.getElementById('friends-search-input'),
        searchBtn: document.getElementById('btn-friends-search'),
        searchResults: document.getElementById('friends-search-results'),

        incomingCount: document.getElementById('incoming-requests-count'),
        incomingList: document.getElementById('incoming-requests-list'),

        acceptedCount: document.getElementById('accepted-friends-count'),
        acceptedList: document.getElementById('accepted-friends-list'),
        statusFilter: document.getElementById('friends-status-filter'),
        refreshBtn: document.getElementById('btn-friends-refresh'),

        summaryFriends: document.getElementById('summary-friends-count'),
        summaryOnline: document.getElementById('summary-online-count'),
        summaryPending: document.getElementById('summary-pending-count'),
    };

    let cachedFriends = [];
    let cachedIncoming = [];
    let lastSearchQuery = '';
    let searchDebounceTimer = null;
    let notificationTimer = null;

    function showNotice(message, type = 'info') {
        if (!els.notification || !els.notificationText) return;
        els.notificationText.textContent = message;
        els.notification.className = `fr-alert ${type}`;

        if (notificationTimer) clearTimeout(notificationTimer);
        notificationTimer = setTimeout(() => {
            els.notification?.classList.add('fr-hidden');
        }, 5000);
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

    function createAvatarElement(name, isOnline) {
        const avatar = document.createElement('div');
        avatar.className = 'fr-avatar';
        avatar.textContent = (name || '?').trim().charAt(0).toUpperCase();

        const dot = document.createElement('span');
        dot.className = `fr-avatar-dot ${isOnline ? 'online' : ''}`.trim();
        avatar.appendChild(dot);

        return avatar;
    }

    function createOnlinePill(isOnline) {
        const pill = document.createElement('span');
        pill.className = `fr-status-pill ${isOnline ? 'online' : 'offline'}`;
        const dot = document.createElement('span');
        dot.className = 'dot';
        const label = document.createElement('span');
        label.textContent = isOnline ? 'Online' : 'Offline';
        pill.appendChild(dot);
        pill.appendChild(label);
        return pill;
    }

    // -------------------------------------------------------------------------
    // Load Incoming Requests & Verified Friends
    // -------------------------------------------------------------------------

    async function loadFriendsData() {
        try {
            const res = await apiRequest(urls.friends, { method: 'GET' });
            if (!res.ok || !res.data?.ok) return;

            cachedIncoming = Array.isArray(res.data.incoming_requests) ? res.data.incoming_requests : [];
            cachedFriends = Array.isArray(res.data.friends) ? res.data.friends : [];

            const counts = res.data.counts || {
                friends: cachedFriends.length,
                online: cachedFriends.filter((f) => f.is_online).length,
                incoming_requests: cachedIncoming.length,
            };

            if (els.incomingCount) els.incomingCount.textContent = String(counts.incoming_requests);
            if (els.acceptedCount) els.acceptedCount.textContent = String(counts.friends);
            if (els.summaryFriends) els.summaryFriends.textContent = `${counts.friends} Teman`;
            if (els.summaryOnline) els.summaryOnline.textContent = `${counts.online} Online`;
            if (els.summaryPending) els.summaryPending.textContent = `${counts.incoming_requests} Permintaan`;

            renderIncomingRequests();
            renderAcceptedFriends();
        } catch (_) {}
    }

    function renderIncomingRequests() {
        if (!els.incomingList) return;
        els.incomingList.innerHTML = '';

        if (cachedIncoming.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'fr-empty';
            empty.textContent = 'Tidak ada permintaan pertemanan masuk saat ini.';
            els.incomingList.appendChild(empty);
            return;
        }

        cachedIncoming.forEach((req) => {
            const row = document.createElement('div');
            row.className = 'fr-item';

            const person = document.createElement('div');
            person.className = 'fr-person';
            person.appendChild(createAvatarElement(req.name, req.is_online));

            const meta = document.createElement('div');
            meta.className = 'fr-meta';

            const nameRow = document.createElement('div');
            nameRow.className = 'fr-name-row';

            const nameEl = document.createElement('strong');
            nameEl.textContent = req.name || 'Mahasiswa USU';
            nameRow.appendChild(nameEl);
            nameRow.appendChild(createOnlinePill(req.is_online));

            const sub = document.createElement('div');
            sub.className = 'fr-sub';
            sub.textContent = [req.nim ? `NIM: ${req.nim}` : '', req.faculty, req.study_program]
                .filter(Boolean)
                .join(' · ');

            meta.appendChild(nameRow);
            meta.appendChild(sub);
            person.appendChild(meta);

            const actions = document.createElement('div');
            actions.className = 'fr-actions';

            const btnAccept = document.createElement('button');
            btnAccept.type = 'button';
            btnAccept.className = 'primary';
            btnAccept.textContent = '✓ Terima';
            btnAccept.addEventListener('click', () => respondToRequest(req.friendship_id, 'accepted', btnAccept, btnReject));

            const btnReject = document.createElement('button');
            btnReject.type = 'button';
            btnReject.className = 'danger-btn';
            btnReject.textContent = '✕ Tolak';
            btnReject.addEventListener('click', () => respondToRequest(req.friendship_id, 'rejected', btnAccept, btnReject));

            actions.appendChild(btnAccept);
            actions.appendChild(btnReject);

            row.appendChild(person);
            row.appendChild(actions);
            els.incomingList.appendChild(row);
        });
    }

    function renderAcceptedFriends() {
        if (!els.acceptedList) return;
        els.acceptedList.innerHTML = '';

        const filter = els.statusFilter?.value || 'all';
        const filtered = cachedFriends.filter((friend) => {
            if (filter === 'online') return Boolean(friend.is_online);
            if (filter === 'offline') return !friend.is_online;
            return true;
        });

        if (filtered.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'fr-empty';
            empty.textContent = cachedFriends.length === 0
                ? 'Belum ada teman terverifikasi. Cari mahasiswa di atas atau tambahkan teman lewat Random Match.'
                : `Tidak ada teman dengan status ${filter === 'online' ? 'Online' : 'Offline'} saat ini.`;
            els.acceptedList.appendChild(empty);
            return;
        }

        filtered.forEach((friend) => {
            const row = document.createElement('div');
            row.className = 'fr-item';

            const person = document.createElement('div');
            person.className = 'fr-person';
            person.appendChild(createAvatarElement(friend.name, friend.is_online));

            const meta = document.createElement('div');
            meta.className = 'fr-meta';

            const nameRow = document.createElement('div');
            nameRow.className = 'fr-name-row';

            const nameEl = document.createElement('strong');
            nameEl.textContent = friend.name || 'Mahasiswa USU';
            nameRow.appendChild(nameEl);
            nameRow.appendChild(createOnlinePill(friend.is_online));

            const sub = document.createElement('div');
            sub.className = 'fr-sub';
            sub.textContent = [friend.nim ? `NIM: ${friend.nim}` : '', friend.faculty, friend.study_program]
                .filter(Boolean)
                .join(' · ');

            meta.appendChild(nameRow);
            meta.appendChild(sub);
            person.appendChild(meta);

            const actions = document.createElement('div');
            actions.className = 'fr-actions';

            const chatLink = document.createElement('a');
            chatLink.className = 'primary';
            chatLink.href = `${urls.messages}?friend=${encodeURIComponent(friend.nim || '')}`;
            chatLink.textContent = '💬 Chat';
            actions.appendChild(chatLink);

            row.appendChild(person);
            row.appendChild(actions);
            els.acceptedList.appendChild(row);
        });
    }

    // -------------------------------------------------------------------------
    // Search Users & Send / Respond Friend Requests
    // -------------------------------------------------------------------------

    async function performSearch(query) {
        const q = query.trim();
        lastSearchQuery = q;

        if (!els.searchResults) return;
        if (!q) {
            els.searchResults.classList.add('fr-hidden');
            els.searchResults.innerHTML = '';
            return;
        }

        els.searchResults.classList.remove('fr-hidden');
        els.searchResults.innerHTML = '<div class="fr-empty">Mencari mahasiswa...</div>';

        try {
            const res = await apiRequest(`${urls.usersSearch}?q=${encodeURIComponent(q)}`, { method: 'GET' });
            if (q !== lastSearchQuery) return;

            if (!res.ok || !Array.isArray(res.data?.users)) {
                els.searchResults.innerHTML = '<div class="fr-empty">Gagal memuat hasil pencarian.</div>';
                return;
            }

            renderSearchResults(res.data.users);
        } catch (_) {
            els.searchResults.innerHTML = '<div class="fr-empty">Terjadi gangguan jaringan saat mencari pengguna.</div>';
        }
    }

    function renderSearchResults(users) {
        if (!els.searchResults) return;
        els.searchResults.innerHTML = '';

        if (users.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'fr-empty';
            empty.textContent = `Tidak ditemukan mahasiswa dengan kata kunci "${lastSearchQuery}".`;
            els.searchResults.appendChild(empty);
            return;
        }

        const list = document.createElement('div');
        list.className = 'fr-list';

        users.forEach((user) => {
            const row = document.createElement('div');
            row.className = 'fr-item';

            const person = document.createElement('div');
            person.className = 'fr-person';
            person.appendChild(createAvatarElement(user.name, user.is_online));

            const meta = document.createElement('div');
            meta.className = 'fr-meta';

            const nameRow = document.createElement('div');
            nameRow.className = 'fr-name-row';

            const nameEl = document.createElement('strong');
            nameEl.textContent = user.name || 'Mahasiswa USU';
            nameRow.appendChild(nameEl);
            nameRow.appendChild(createOnlinePill(user.is_online));

            const sub = document.createElement('div');
            sub.className = 'fr-sub';
            sub.textContent = [user.nim ? `NIM: ${user.nim}` : '', user.faculty, user.study_program]
                .filter(Boolean)
                .join(' · ');

            meta.appendChild(nameRow);
            meta.appendChild(sub);
            person.appendChild(meta);

            const actions = document.createElement('div');
            actions.className = 'fr-actions';

            const status = user.relationship_status || 'none';

            if (status === 'accepted') {
                const badge = document.createElement('span');
                badge.className = 'fr-status-pill online';
                badge.textContent = '✓ Berteman';
                actions.appendChild(badge);

                const chatLink = document.createElement('a');
                chatLink.className = 'primary';
                chatLink.href = `${urls.messages}?friend=${encodeURIComponent(user.nim || '')}`;
                chatLink.textContent = '💬 Chat';
                actions.appendChild(chatLink);
            } else if (status === 'pending_sent') {
                const btnPending = document.createElement('button');
                btnPending.type = 'button';
                btnPending.className = 'secondary-btn';
                btnPending.disabled = true;
                btnPending.textContent = 'Menunggu Verifikasi';
                actions.appendChild(btnPending);
            } else if (status === 'pending_received') {
                const btnAccept = document.createElement('button');
                btnAccept.type = 'button';
                btnAccept.className = 'primary';
                btnAccept.textContent = '✓ Terima';

                const btnReject = document.createElement('button');
                btnReject.type = 'button';
                btnReject.className = 'danger-btn';
                btnReject.textContent = '✕ Tolak';

                btnAccept.addEventListener('click', () => respondToRequest(user.friendship_id, 'accepted', btnAccept, btnReject));
                btnReject.addEventListener('click', () => respondToRequest(user.friendship_id, 'rejected', btnAccept, btnReject));

                actions.appendChild(btnAccept);
                actions.appendChild(btnReject);
            } else {
                const btnAdd = document.createElement('button');
                btnAdd.type = 'button';
                btnAdd.className = 'primary';
                btnAdd.textContent = '+ Add Friend';
                btnAdd.addEventListener('click', () => sendFriendRequest(user, btnAdd));
                actions.appendChild(btnAdd);
            }

            row.appendChild(person);
            row.appendChild(actions);
            list.appendChild(row);
        });

        els.searchResults.appendChild(list);
    }

    async function sendFriendRequest(user, buttonEl) {
        if (buttonEl) {
            buttonEl.disabled = true;
            buttonEl.textContent = 'Mengirim...';
        }

        try {
            const res = await apiRequest(urls.friendRequest, {
                method: 'POST',
                body: {
                    user_id: user.user_id || user.id,
                    nim: user.nim,
                },
            });

            if (res.ok && res.data?.ok) {
                const rel = res.data.relationship_status || 'pending_sent';
                showNotice(res.data.message || 'Permintaan pertemanan berhasil dikirim.', 'success');
                if (buttonEl) {
                    buttonEl.className = 'secondary-btn';
                    buttonEl.textContent = rel === 'accepted' ? '✓ Berteman' : 'Menunggu Verifikasi';
                    buttonEl.disabled = true;
                }
                await loadFriendsData();
                if (lastSearchQuery) {
                    performSearch(lastSearchQuery);
                }
            } else {
                showNotice(res.data?.message || 'Gagal mengirim permintaan pertemanan.', 'error');
                if (buttonEl) {
                    buttonEl.disabled = false;
                    buttonEl.textContent = '+ Add Friend';
                }
            }
        } catch (_) {
            showNotice('Terjadi gangguan jaringan saat mengirim permintaan pertemanan.', 'error');
            if (buttonEl) {
                buttonEl.disabled = false;
                buttonEl.textContent = '+ Add Friend';
            }
        }
    }

    async function respondToRequest(friendshipId, status, acceptBtn, rejectBtn) {
        if (acceptBtn) acceptBtn.disabled = true;
        if (rejectBtn) rejectBtn.disabled = true;

        try {
            const res = await apiRequest(urls.friendRespond, {
                method: 'POST',
                body: {
                    friendship_id: friendshipId,
                    status,
                },
            });

            if (res.ok && res.data?.ok) {
                showNotice(res.data.message || 'Status permintaan pertemanan diperbarui.', 'success');
                await loadFriendsData();
                if (lastSearchQuery) {
                    performSearch(lastSearchQuery);
                }
            } else {
                showNotice(res.data?.message || 'Gagal memperbarui permintaan pertemanan.', 'error');
                if (acceptBtn) acceptBtn.disabled = false;
                if (rejectBtn) rejectBtn.disabled = false;
            }
        } catch (_) {
            showNotice('Gangguan jaringan saat memproses permintaan pertemanan.', 'error');
            if (acceptBtn) acceptBtn.disabled = false;
            if (rejectBtn) rejectBtn.disabled = false;
        }
    }

    // -------------------------------------------------------------------------
    // Event Listeners & Init
    // -------------------------------------------------------------------------

    function bindEvents() {
        els.notificationClose?.addEventListener('click', () => {
            els.notification?.classList.add('fr-hidden');
        });

        els.searchForm?.addEventListener('submit', (e) => {
            e.preventDefault();
            performSearch(els.searchInput?.value || '');
        });

        els.searchInput?.addEventListener('input', () => {
            if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
            const value = els.searchInput.value;
            if (!value.trim()) {
                els.searchResults?.classList.add('fr-hidden');
                return;
            }
            searchDebounceTimer = setTimeout(() => {
                performSearch(value);
            }, 300);
        });

        els.statusFilter?.addEventListener('change', renderAcceptedFriends);
        els.refreshBtn?.addEventListener('click', loadFriendsData);
    }

    document.addEventListener('DOMContentLoaded', () => {
        bindEvents();
        loadFriendsData();
        setInterval(loadFriendsData, REFRESH_INTERVAL_MS);
    });
})();
