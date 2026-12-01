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

    const STATUS_LABELS = {
        pending: 'Pending review',
        active: 'Active',
        flagged: 'Flagged',
        archived: 'Denied'
    };

    const STATUS_CLASSES = {
        pending: 'text-bg-warning',
        active: 'text-bg-success',
        flagged: 'text-bg-danger',
        archived: 'text-bg-secondary'
    };

    const state = {
        pins: [],
        statusFilter: 'pending',
        denyLocationId: null
    };

    const $ = (id) => document.getElementById(id);

    const pinsTableBody = $('pinsTableBody');
    const pinsAlert = $('pinsAlert');
    const statusFilter = $('pinsStatusFilter');
    const denyModal = new bootstrap.Modal($('denyPinModal'));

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

    function statusBadge(status) {
        const label = STATUS_LABELS[status] || status;
        const variant = STATUS_CLASSES[status] || 'text-bg-secondary';

        return `<span class="badge ${variant}">${escapeHtml(label)}</span>`;
    }

    function alertBox(message, variant = 'danger') {
        pinsAlert.innerHTML = `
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

    function roomSummary(pin) {
        const rooms = Array.isArray(pin.rooms) ? pin.rooms : [];

        if (rooms.length === 0) {
            return '<span class="text-muted">No rooms</span>';
        }

        return rooms.map((room) => {
            const type = ROOM_LABELS[room.room_type] || room.room_type;
            const details = [room.room_label, room.room_floor].filter(Boolean).join(' · ');

            return `<div class="small">${escapeHtml(type)} — ${escapeHtml(details)}</div>`;
        }).join('');
    }

    function filteredPins() {
        if (state.statusFilter === '') {
            return state.pins;
        }

        return state.pins.filter((pin) => pin.location_status === state.statusFilter);
    }

    function renderPins() {
        const pins = filteredPins();

        if (pins.length === 0) {
            pinsTableBody.innerHTML = `
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">
                        No pins match this filter.
                    </td>
                </tr>
            `;
            return;
        }

        pinsTableBody.innerHTML = pins.map((pin) => {
            const canReview = pin.location_status === 'pending' || pin.location_status === 'flagged';
            const rejection = pin.location_status === 'archived' && pin.rejection_reason
                ? `<div class="small text-danger mt-1">${escapeHtml(pin.rejection_reason)}</div>`
                : '';

            const actions = canReview
                ? `
                    <button type="button" class="btn btn-sm btn-success" data-action="approve" data-location-id="${pin.location_id}">
                        Approve
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-action="deny" data-location-id="${pin.location_id}">
                        Deny
                    </button>
                `
                : '<span class="text-muted small">Reviewed</span>';

            return `
                <tr>
                    <td>
                        <div class="fw-semibold">${escapeHtml(pin.location_name)}</div>
                        <div class="small text-muted">${escapeHtml(pin.location_address)}</div>
                        ${pin.location_description
                            ? `<div class="small text-muted">${escapeHtml(pin.location_description)}</div>`
                            : ''}
                        <div class="small text-muted">
                            ${escapeHtml(pin.latitude)}, ${escapeHtml(pin.longitude)} · ${escapeHtml(pin.location_category)}
                        </div>
                    </td>
                    <td class="small">
                        ${pin.created_by_username ? `@${escapeHtml(pin.created_by_username)}` : '<span class="text-muted">Unknown</span>'}
                    </td>
                    <td>${roomSummary(pin)}</td>
                    <td>${statusBadge(pin.location_status)}${rejection}</td>
                    <td class="small text-muted">${escapeHtml(formatDate(pin.updated_at))}</td>
                    <td class="text-end text-nowrap">${actions}</td>
                </tr>
            `;
        }).join('');
    }

    function updatePendingBadge() {
        const pending = state.pins.filter((pin) => pin.location_status === 'pending').length;
        const badge = $('pendingPinsCount');

        badge.textContent = String(pending);
        badge.classList.toggle('d-none', pending === 0);
    }

    async function loadPins() {
        pinsTableBody.innerHTML = `
            <tr>
                <td colspan="6" class="text-center text-muted py-4">Loading pins…</td>
            </tr>
        `;

        try {
            const data = await apiRequest(`${API_BASE}/admin-pins.php`);
            state.pins = data.pins || [];
            updatePendingBadge();
            renderPins();
        } catch (error) {
            pinsTableBody.innerHTML = `
                <tr>
                    <td colspan="6" class="text-center text-danger py-4">${escapeHtml(error.message)}</td>
                </tr>
            `;
        }
    }

    async function reviewPin(locationId, action, reason = '') {
        const data = await apiRequest(`${API_BASE}/admin-pins.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN
            },
            body: JSON.stringify({
                location_id: locationId,
                action,
                reason
            })
        });

        return data;
    }

    pinsTableBody.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action]');

        if (!button) {
            return;
        }

        const locationId = Number(button.dataset.locationId);
        const pin = state.pins.find((item) => item.location_id === locationId);

        if (!pin) {
            return;
        }

        if (button.dataset.action === 'approve') {
            if (!window.confirm(`Approve "${pin.location_name}" and publish it on the map?`)) {
                return;
            }

            button.disabled = true;

            try {
                await reviewPin(locationId, 'approve');
                alertBox('Pin approved and published.', 'success');
                await loadPins();
            } catch (error) {
                alertBox(error.message);
                button.disabled = false;
            }

            return;
        }

        if (button.dataset.action === 'deny') {
            state.denyLocationId = locationId;
            $('denyPinLocationId').value = String(locationId);
            $('denyPinSummary').textContent = `${pin.location_name} — ${pin.location_address}`;
            $('denyPinReason').value = '';
            $('denyPinError').classList.add('d-none');
            denyModal.show();
        }
    });

    $('denyPinForm').addEventListener('submit', async (event) => {
        event.preventDefault();

        const errorBox = $('denyPinError');
        const submitButton = $('denyPinSubmitBtn');
        const locationId = Number($('denyPinLocationId').value);

        errorBox.classList.add('d-none');
        submitButton.disabled = true;
        submitButton.textContent = 'Denying…';

        try {
            await reviewPin(locationId, 'reject', $('denyPinReason').value.trim());
            denyModal.hide();
            alertBox('Pin denied. The manager can edit and resubmit it.', 'success');
            await loadPins();
        } catch (error) {
            errorBox.textContent = error.message;
            errorBox.classList.remove('d-none');
        } finally {
            submitButton.disabled = false;
            submitButton.textContent = 'Deny pin';
        }
    });

    statusFilter.addEventListener('change', () => {
        state.statusFilter = statusFilter.value;
        renderPins();
    });

    $('refreshPinsBtn').addEventListener('click', loadPins);

    document.addEventListener('ew:pin-changes-updated', loadPins);

    loadPins();
})();
