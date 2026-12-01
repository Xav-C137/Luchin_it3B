(() => {
    'use strict';

    const config = window.EW_ADMIN_CONFIG || {};
    const API_BASE = config.apiBase || '';
    const APP_BASE = config.appBase || '';
    const CSRF_TOKEN = config.csrfToken || '';

    const ROOM_LABELS = {
        mens: "Men's",
        womens: "Women's",
        all_gender: 'All-gender',
        family: 'Family'
    };

    const state = {
        requests: []
    };

    const $ = (id) => document.getElementById(id);

    const changesTableBody = $('changesTableBody');
    const changesAlert = $('changesAlert');
    const denyModal = new bootstrap.Modal($('denyChangeModal'));

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        })[character]);
    }

    function formatDate(value) {
        if (!value) {
            return '—';
        }

        const date = new Date(String(value).replace(' ', 'T'));

        if (Number.isNaN(date.getTime())) {
            return String(value);
        }

        return new Intl.DateTimeFormat(undefined, {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit'
        }).format(date);
    }

    function alertBox(message, variant = 'danger') {
        changesAlert.innerHTML = `
            <div class="alert alert-${variant} alert-dismissible fade show" role="alert">
                ${escapeHtml(message)}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        `;
    }

    async function apiRequest(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: 'application/json',
                ...(options.headers || {})
            },
            credentials: 'same-origin'
        });

        if (response.status === 401) {
            window.location.href = `${APP_BASE}/index.php`;
            return null;
        }

        const data = await response.json().catch(() => null);

        if (!response.ok || !data || !data.ok) {
            throw new Error((data && data.error) || 'The request could not be completed.');
        }

        return data;
    }

    function roomSummary(rooms) {
        if (!Array.isArray(rooms) || rooms.length === 0) {
            return '<div class="small text-muted">No rooms in the proposed change</div>';
        }

        return rooms.map((room) => {
            const type = ROOM_LABELS[room.room_type] || room.room_type;
            const details = [room.room_label, room.room_floor].filter(Boolean).join(' · ');

            return `<div class="small">${escapeHtml(type)} — ${escapeHtml(details)}</div>`;
        }).join('');
    }

    function changeDetails(request) {
        if (request.request_type === 'delete') {
            return `
                <span class="badge text-bg-danger">Delete pin</span>
                <div class="small text-muted mt-1">The pin and all of its rooms and ratings will be removed.</div>
            `;
        }

        const payload = request.payload || {};
        const current = request.current || {};
        const lines = [];

        if (payload.location_name && payload.location_name !== current.location_name) {
            lines.push(`<div class="small"><span class="text-muted">Name:</span> ${escapeHtml(current.location_name)} → <strong>${escapeHtml(payload.location_name)}</strong></div>`);
        }

        if (payload.location_address && payload.location_address !== current.location_address) {
            lines.push(`<div class="small"><span class="text-muted">Address:</span> ${escapeHtml(current.location_address)} → <strong>${escapeHtml(payload.location_address)}</strong></div>`);
        }

        if (payload.latitude !== undefined && payload.longitude !== undefined) {
            const moved = Number(payload.latitude) !== Number(current.latitude)
                || Number(payload.longitude) !== Number(current.longitude);

            if (moved) {
                lines.push(`<div class="small"><span class="text-muted">Location:</span> ${escapeHtml(current.latitude)}, ${escapeHtml(current.longitude)} → <strong>${escapeHtml(payload.latitude)}, ${escapeHtml(payload.longitude)}</strong></div>`);
            }
        }

        lines.push(roomSummary(payload.rooms));

        return `
            <span class="badge text-bg-primary">Edit pin</span>
            <div class="mt-1">${lines.join('')}</div>
        `;
    }

    function renderRequests() {
        if (state.requests.length === 0) {
            changesTableBody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center text-muted py-4">
                        No pending changes. Manager edits and deletions will appear here.
                    </td>
                </tr>
            `;
            return;
        }

        changesTableBody.innerHTML = state.requests.map((request) => {
            const current = request.current || {};

            return `
                <tr>
                    <td>
                        <div class="fw-semibold">${escapeHtml(current.location_name)}</div>
                        <div class="small text-muted">${escapeHtml(current.location_address)}</div>
                        <div class="small text-muted">${escapeHtml(current.latitude)}, ${escapeHtml(current.longitude)}</div>
                    </td>
                    <td class="small">@${escapeHtml(request.manager_username)}</td>
                    <td>${changeDetails(request)}</td>
                    <td class="small text-muted">${escapeHtml(formatDate(request.created_at))}</td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-success" data-action="approve" data-request-id="${request.request_id}">
                            Approve
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" data-action="deny" data-request-id="${request.request_id}">
                            Deny
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function updatePendingBadge() {
        const badge = $('pendingChangesCount');

        badge.textContent = String(state.requests.length);
        badge.classList.toggle('d-none', state.requests.length === 0);
    }

    async function loadRequests() {
        changesTableBody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center text-muted py-4">Loading change requests…</td>
            </tr>
        `;

        try {
            const data = await apiRequest(`${API_BASE}/admin-pin-changes.php`);
            state.requests = data.requests || [];
            updatePendingBadge();
            renderRequests();
        } catch (error) {
            changesTableBody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center text-danger py-4">${escapeHtml(error.message)}</td>
                </tr>
            `;
        }
    }

    async function reviewChange(requestId, action, reason = '') {
        return apiRequest(`${API_BASE}/admin-pin-changes.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN
            },
            body: JSON.stringify({
                request_id: requestId,
                action,
                reason
            })
        });
    }

    changesTableBody.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action]');

        if (!button) {
            return;
        }

        const requestId = Number(button.dataset.requestId);
        const request = state.requests.find((item) => item.request_id === requestId);

        if (!request) {
            return;
        }

        if (button.dataset.action === 'approve') {
            const current = request.current || {};
            const message = request.request_type === 'delete'
                ? `Approve deleting "${current.location_name}"? This cannot be undone.`
                : `Approve the proposed changes to "${current.location_name}"?`;

            if (!window.confirm(message)) {
                return;
            }

            button.disabled = true;

            try {
                await reviewChange(requestId, 'approve');
                alertBox(
                    request.request_type === 'delete'
                        ? 'Deletion approved and the pin was removed.'
                        : 'Pin changes approved and published.',
                    'success'
                );
                await loadRequests();
                document.dispatchEvent(new CustomEvent('ew:pin-changes-updated'));
            } catch (error) {
                alertBox(error.message);
                button.disabled = false;
            }

            return;
        }

        if (button.dataset.action === 'deny') {
            const current = request.current || {};

            $('denyChangeRequestId').value = String(requestId);
            $('denyChangeSummary').textContent = `${current.location_name} — ${
                request.request_type === 'delete' ? 'delete request' : 'edit request'
            }`;
            $('denyChangeReason').value = '';
            $('denyChangeError').classList.add('d-none');
            denyModal.show();
        }
    });

    $('denyChangeForm').addEventListener('submit', async (event) => {
        event.preventDefault();

        const errorBox = $('denyChangeError');
        const submitButton = $('denyChangeSubmitBtn');
        const requestId = Number($('denyChangeRequestId').value);

        errorBox.classList.add('d-none');
        submitButton.disabled = true;
        submitButton.textContent = 'Denying…';

        try {
            await reviewChange(requestId, 'reject', $('denyChangeReason').value.trim());
            denyModal.hide();
            alertBox('Change denied. The manager can review the reason and submit again.', 'success');
            await loadRequests();
            document.dispatchEvent(new CustomEvent('ew:pin-changes-updated'));
        } catch (error) {
            errorBox.textContent = error.message;
            errorBox.classList.remove('d-none');
        } finally {
            submitButton.disabled = false;
            submitButton.textContent = 'Deny change';
        }
    });

    $('refreshChangesBtn').addEventListener('click', loadRequests);

    document.querySelector('button[data-bs-target="#tab-pin-changes"]')
        ?.addEventListener('shown.bs.tab', loadRequests);

    loadRequests();
})();
