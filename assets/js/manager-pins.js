(() => {
    'use strict';

    const config = window.EW_MANAGER_CONFIG || {};
    const API_BASE = config.apiBase || '';
    const CSRF_TOKEN = config.csrfToken || '';
    const APP_BASE = config.appBase || '';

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

    const STATUS_COLORS = {
        pending: '#f9a825',
        active: '#2e7d32',
        flagged: '#c62828',
        archived: '#6c757d'
    };

    const SCHOOL_CENTER = [8.360105, 124.868165];

    const state = {
        pins: [],
        editingId: null
    };

    const $ = (id) => document.getElementById(id);

    const pinsTableBody = $('pinsTableBody');
    const pinAlert = $('pinAlert');
    const roomEditor = $('roomEditor');
    const pinForm = $('pinForm');
    const pinModalElement = $('pinModal');
    const pinModal = new bootstrap.Modal(pinModalElement);
    const managerMapElement = $('managerMap');
    const managerMapStatus = $('managerMapStatus');
    let managerMap = null;
    let managerMarkers = null;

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

    function initManagerMap() {
        if (!managerMapElement || typeof L === 'undefined') {
            if (managerMapStatus) {
                managerMapStatus.textContent = 'Map could not be loaded.';
            }

            return;
        }

        managerMap = L.map('managerMap', {
            zoomControl: true,
            scrollWheelZoom: true
        }).setView(SCHOOL_CENTER, 16);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors'
        }).addTo(managerMap);

        managerMarkers = L.layerGroup().addTo(managerMap);
    }

    function renderManagerMap() {
        if (!managerMap || !managerMarkers) {
            return;
        }

        managerMarkers.clearLayers();

        const pins = state.pins.filter((pin) => {
            const latitude = Number(pin.latitude);
            const longitude = Number(pin.longitude);

            return Number.isFinite(latitude) && Number.isFinite(longitude);
        });

        if (pins.length === 0) {
            managerMap.setView(SCHOOL_CENTER, 16);

            if (managerMapStatus) {
                managerMapStatus.textContent = 'No pins to show yet. Add a pin below.';
            }

            return;
        }

        const bounds = [];

        pins.forEach((pin) => {
            const latitude = Number(pin.latitude);
            const longitude = Number(pin.longitude);
            const color = STATUS_COLORS[pin.location_status] || '#6c757d';
            const roomCount = Array.isArray(pin.rooms) ? pin.rooms.length : 0;
            const status = STATUS_LABELS[pin.location_status] || pin.location_status;

            const marker = L.circleMarker([latitude, longitude], {
                radius: 11,
                color: '#ffffff',
                weight: 3,
                fillColor: color,
                fillOpacity: 1
            });

            marker.bindPopup(`
                <div class="fw-semibold mb-1">${escapeHtml(pin.location_name)}</div>
                <div class="small mb-1">${escapeHtml(status)} · ${roomCount} room${roomCount === 1 ? '' : 's'}</div>
                <div class="small text-muted">${latitude.toFixed(5)}, ${longitude.toFixed(5)}</div>
            `);

            marker.addTo(managerMarkers);
            bounds.push([latitude, longitude]);
        });

        if (bounds.length === 1) {
            managerMap.setView(bounds[0], 17);
        } else {
            managerMap.fitBounds(bounds, { padding: [32, 32], maxZoom: 17 });
        }

        if (managerMapStatus) {
            managerMapStatus.textContent = `${pins.length} pin${pins.length === 1 ? '' : 's'} on the map.`;
        }
    }

    function statusBadge(status) {
        const label = STATUS_LABELS[status] || status;
        const variant = STATUS_CLASSES[status] || 'text-bg-secondary';

        return `<span class="badge ${variant}">${escapeHtml(label)}</span>`;
    }

    function showAlert(message, variant = 'danger') {
        pinAlert.innerHTML = `
            <div class="alert alert-${variant} alert-dismissible fade show" role="alert">
                ${escapeHtml(message)}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        `;
    }

    function clearAlert() {
        pinAlert.innerHTML = '';
    }

    function showToast(message, variant = 'dark') {
        const container = $('toastContainer');
        const id = `toast-${Date.now()}`;
        const html = `
            <div id="${id}" class="toast align-items-center text-bg-${variant} border-0" role="status" aria-live="polite" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body">${escapeHtml(message)}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>
        `;

        container.insertAdjacentHTML('beforeend', html);

        const element = document.getElementById(id);
        const toast = new bootstrap.Toast(element, { delay: 4000 });

        element.addEventListener('hidden.bs.toast', () => element.remove());
        toast.show();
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

    function renderPins() {
        if (state.pins.length === 0) {
            pinsTableBody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center text-muted py-4">
                        No pins yet. Add your first comfort room pin.
                    </td>
                </tr>
            `;
            return;
        }

        pinsTableBody.innerHTML = state.pins.map((pin) => {
            const rejection = pin.location_status === 'archived' && pin.rejection_reason
                ? `<div class="small text-danger mt-1">${escapeHtml(pin.rejection_reason)}</div>`
                : '';
            const pendingRequest = pin.pending_request || null;
            const pendingBadge = pendingRequest
                ? `<div class="mt-1"><span class="badge text-bg-info">${
                    pendingRequest.request_type === 'delete'
                        ? 'Deletion pending review'
                        : 'Edit pending review'
                }</span></div>`
                : '';
            const deniedChange = !pendingRequest
                && pin.latest_change
                && pin.latest_change.request_status === 'rejected'
                ? `<div class="small text-danger mt-1">${
                    pin.latest_change.review_note
                        ? `Change denied: ${escapeHtml(pin.latest_change.review_note)}`
                        : 'Your last change was denied.'
                }</div>`
                : '';

            let actions;

            if (pendingRequest) {
                actions = `
                    ${pendingRequest.request_type === 'update'
                        ? `<button type="button" class="btn btn-sm btn-outline-dark" data-action="edit" data-location-id="${pin.location_id}">
                                Edit request
                           </button>`
                        : ''}
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-action="cancel-request" data-location-id="${pin.location_id}">
                        Cancel request
                    </button>
                `;
            } else {
                actions = `
                    <button type="button" class="btn btn-sm btn-outline-dark" data-action="edit" data-location-id="${pin.location_id}">
                        ${pin.location_status === 'archived' ? 'Edit &amp; resubmit' : 'Edit'}
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-action="delete" data-location-id="${pin.location_id}">
                        Delete
                    </button>
                `;
            }

            return `
                <tr>
                    <td>
                        <div class="fw-semibold">${escapeHtml(pin.location_name)}</div>
                        ${pin.location_description
                            ? `<div class="small text-muted">${escapeHtml(pin.location_description)}</div>`
                            : ''}
                    </td>
                    <td>${roomSummary(pin)}</td>
                    <td>${statusBadge(pin.location_status)}${pendingBadge}${rejection}${deniedChange}</td>
                    <td class="small text-muted">${escapeHtml(formatDate(pin.updated_at))}</td>
                    <td class="text-end text-nowrap">${actions}</td>
                </tr>
            `;
        }).join('');
    }

    async function loadPins() {
        pinsTableBody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center text-muted py-4">Loading pins…</td>
            </tr>
        `;

        try {
            const data = await apiRequest(`${API_BASE}/manager-pins.php`);
            state.pins = data.pins || [];
            renderPins();
            renderManagerMap();
        } catch (error) {
            pinsTableBody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center text-danger py-4">${escapeHtml(error.message)}</td>
                </tr>
            `;

            if (managerMapStatus) {
                managerMapStatus.textContent = 'Could not load map pins.';
            }
        }
    }

    function addRoomRow(room = {}) {
        const row = document.createElement('div');
        row.className = 'room-editor-row';
        row.dataset.roomRow = '';

        row.innerHTML = `
            <input type="hidden" data-room-id value="${room.comfort_room_id ? Number(room.comfort_room_id) : ''}">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small mb-1">Room type</label>
                    <select class="form-select form-select-sm" data-room-type>
                        ${Object.entries(ROOM_LABELS).map(([value, label]) => `
                            <option value="${value}" ${room.room_type === value ? 'selected' : ''}>${escapeHtml(label)}</option>
                        `).join('')}
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1">Building / label</label>
                    <input class="form-control form-control-sm" data-room-label maxlength="60"
                           value="${escapeHtml(room.room_label || '')}" placeholder="e.g. Main Building">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Floor <span class="text-muted">(optional)</span></label>
                    <input class="form-control form-control-sm" data-room-floor maxlength="30"
                           value="${escapeHtml(room.room_floor || '')}" placeholder="e.g. Ground floor">
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-sm btn-outline-danger w-100" data-remove-room>Remove</button>
                </div>
            </div>
        `;

        roomEditor.appendChild(row);
    }

    function resetForm() {
        state.editingId = null;
        pinForm.reset();
        $('pinLocationId').value = '';
        $('pinModalTitle').textContent = 'Add comfort room pin';
        $('pinModalSubtitle').textContent = 'Saves as pending for administrator review.';
        $('locationLatitude').value = '8.360105';
        $('locationLongitude').value = '124.868165';
        $('pinFormError').classList.add('d-none');
        roomEditor.innerHTML = '';
        addRoomRow();
    }

    function openCreate() {
        clearAlert();
        resetForm();
        pinModal.show();
    }

    function openEdit(pin) {
        clearAlert();
        resetForm();

        const pendingRequest = pin.pending_request || null;
        const staged = pendingRequest && pendingRequest.request_type === 'update'
            ? pendingRequest.payload
            : null;
        const source = staged || pin;

        state.editingId = pin.location_id;
        $('pinLocationId').value = String(pin.location_id);

        if (staged) {
            $('pinModalTitle').textContent = 'Edit pending request';
            $('pinModalSubtitle').textContent = 'This edit is waiting for an administrator to approve it.';
        } else {
            $('pinModalTitle').textContent = 'Edit comfort room pin';

            if (pin.location_status === 'archived' || pin.location_status === 'flagged') {
                $('pinModalSubtitle').textContent = 'Saving will resubmit this pin for administrator review.';
            } else if (pin.location_status === 'active') {
                $('pinModalSubtitle').textContent = 'Changes to a published pin are sent to an administrator for approval.';
            } else {
                $('pinModalSubtitle').textContent = 'Saves changes directly while this pin is still awaiting approval.';
            }
        }

        $('locationName').value = source.location_name || '';
        $('locationDescription').value = source.location_description || '';
        $('locationLatitude').value = source.latitude;
        $('locationLongitude').value = source.longitude;

        roomEditor.innerHTML = '';

        if (Array.isArray(source.rooms) && source.rooms.length > 0) {
            source.rooms.forEach((room) => addRoomRow(room));
        } else {
            addRoomRow();
        }

        pinModal.show();
    }

    function collectRooms() {
        return Array.from(roomEditor.querySelectorAll('[data-room-row]')).map((row) => {
            const roomId = row.querySelector('[data-room-id]').value;

            return {
                comfort_room_id: roomId ? Number(roomId) : undefined,
                room_type: row.querySelector('[data-room-type]').value,
                room_label: row.querySelector('[data-room-label]').value.trim(),
                room_floor: row.querySelector('[data-room-floor]').value.trim()
            };
        });
    }

    function setSubmitting(isSubmitting) {
        $('pinSubmitBtn').disabled = isSubmitting;
        $('pinSubmitBtn').textContent = isSubmitting ? 'Saving…' : 'Save pin';
    }

    pinForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        const errorBox = $('pinFormError');
        errorBox.classList.add('d-none');

        const rooms = collectRooms();

        if (rooms.length === 0) {
            errorBox.textContent = 'Add at least one comfort room.';
            errorBox.classList.remove('d-none');
            return;
        }

        const payload = {
            location_name: $('locationName').value.trim(),
            location_description: $('locationDescription').value.trim(),
            latitude: $('locationLatitude').value,
            longitude: $('locationLongitude').value,
            rooms
        };

        const isEdit = state.editingId !== null;
        const url = isEdit
            ? `${API_BASE}/manager-pins.php?location_id=${encodeURIComponent(state.editingId)}`
            : `${API_BASE}/manager-pins.php`;

        setSubmitting(true);

        try {
            const data = await apiRequest(url, {
                method: isEdit ? 'PATCH' : 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN
                },
                body: JSON.stringify(payload)
            });

            pinModal.hide();

            if (data && data.pending) {
                showToast('Change submitted for admin review.', 'success');
            } else {
                showToast(isEdit ? 'Pin updated.' : 'Pin submitted for admin review.', 'success');
            }

            await loadPins();
        } catch (error) {
            errorBox.textContent = error.message;
            errorBox.classList.remove('d-none');
        } finally {
            setSubmitting(false);
        }
    });

    roomEditor.addEventListener('click', (event) => {
        const removeButton = event.target.closest('[data-remove-room]');

        if (!removeButton) {
            return;
        }

        if (roomEditor.querySelectorAll('[data-room-row]').length <= 1) {
            showToast('Keep at least one comfort room on the pin.', 'warning');
            return;
        }

        removeButton.closest('[data-room-row]').remove();
    });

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

        if (button.dataset.action === 'edit') {
            openEdit(pin);
            return;
        }

        if (button.dataset.action === 'cancel-request') {
            if (!window.confirm(`Cancel the pending change for "${pin.location_name}"?`)) {
                return;
            }

            button.disabled = true;

            try {
                await apiRequest(
                    `${API_BASE}/manager-pins.php?location_id=${encodeURIComponent(locationId)}&cancel_request=1`,
                    {
                        method: 'DELETE',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': CSRF_TOKEN
                        },
                        body: JSON.stringify({ location_id: locationId })
                    }
                );

                showToast('Pending change cancelled.', 'success');
                await loadPins();
            } catch (error) {
                showAlert(error.message);
                button.disabled = false;
            }

            return;
        }

        if (button.dataset.action === 'delete') {
            const requiresReview = pin.location_status === 'active';
            const message = requiresReview
                ? `Request deletion of "${pin.location_name}"? An administrator must approve it before the pin is removed.`
                : `Delete "${pin.location_name}" and all of its rooms and ratings?`;

            if (!window.confirm(message)) {
                return;
            }

            try {
                const data = await apiRequest(`${API_BASE}/manager-pins.php?location_id=${encodeURIComponent(locationId)}`, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': CSRF_TOKEN
                    },
                    body: JSON.stringify({ location_id: locationId })
                });

                showToast(
                    data && data.pending
                        ? 'Deletion sent to admin for review.'
                        : 'Pin deleted.',
                    'success'
                );
                await loadPins();
            } catch (error) {
                showAlert(error.message);
            }
        }
    });

    $('addPinBtn').addEventListener('click', openCreate);
    $('addRoomBtn').addEventListener('click', () => addRoomRow());
    $('refreshPinsBtn').addEventListener('click', loadPins);

    initManagerMap();
    loadPins();
})();
