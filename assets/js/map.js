(() => {
    'use strict';

    const config = window.EW_CONFIG || {};
    const API_BASE = config.apiBase || '';
    const APP_BASE = config.appBase || '';
    const CSRF_TOKEN = config.csrfToken || '';

    const LOGIN_URL = config.loginUrl || `${APP_BASE}/index.php`;
    const READ_ONLY = config.readOnly === true;

    const ROOM_LABELS = {
        mens: "Men's",
        womens: "Women's",
        all_gender: 'All-gender',
        family: 'Family'
    };

    const SCORE_HINTS = {
        1: 'Basically a spa. Suspicious.',
        2: 'Clean. Are you sure you are in the right place?',
        3: 'Minor concerns. Manageable.',
        4: 'Fine, if you do not breathe too deeply.',
        5: 'The bar was underground.',
        6: 'Questionable. Proceed with caution.',
        7: 'The soap has opinions.',
        8: 'Bring your own everything.',
        9: 'A bold choose-your-own-adventure.',
        10: 'Hazmat suit recommended.'
    };

    const state = {
        locations: [],
        markers: new Map(),
        selectedId: null,
        filterType: 'all',
        hideUnrated: false
    };

    const $ = (id) => document.getElementById(id);

    const panel = $('locationPanel');
    const panelContent = $('panelContent');
    const ratingForm = $('ratingForm');
    const ratingModalElement = $('ratingModal');

    const map = L.map('map', {
        zoomControl: true,
        preferCanvas: true
    }).setView([8.360105, 124.868165], 18);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors'
    }).addTo(map);

    const cluster = L.markerClusterGroup({
        showCoverageOnHover: false,
        maxClusterRadius: 55,
        iconCreateFunction: (group) => L.divIcon({
            className: 'ew-cluster-wrap',
            html: `<div class="ew-cluster-icon">${group.getChildCount()}</div>`,
            iconSize: [42, 42]
        })
    });

    map.addLayer(cluster);

    const ratingModal = new bootstrap.Modal(ratingModalElement);

    let loadController = null;
    let loadTimer = null;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        })[character]);
    }

    function scoreColor(score) {
        if (score === null || score === undefined) {
            return '#6c757d';
        }

        const value = Number(score);

        if (value <= 2) return '#2e7d32';
        if (value <= 4) return '#7cb342';
        if (value <= 6) return '#f9a825';
        if (value <= 8) return '#ef6c00';
        return '#c62828';
    }

    function pinIcon(score) {
        const text = score === null || score === undefined ? '?' : Number(score).toFixed(1);

        return L.divIcon({
            className: 'ew-pin-wrap',
            html: `<div class="ew-pin" style="background:${scoreColor(score)}">${escapeHtml(text)}</div>`,
            iconSize: [36, 36],
            iconAnchor: [18, 18]
        });
    }

    function formatDate(value) {
        if (!value) {
            return 'never';
        }

        const date = new Date(String(value).replace(' ', 'T'));

        if (Number.isNaN(date.getTime())) {
            return String(value);
        }

        return new Intl.DateTimeFormat(undefined, {
            month: 'short',
            day: 'numeric',
            hour: 'numeric',
            minute: '2-digit'
        }).format(date);
    }

    function filteredRooms(location) {
        return (location.rooms || []).filter((room) => (
            state.filterType === 'all' || room.room_type === state.filterType
        ));
    }

    function computeOverall(rooms) {
        let weightedTotal = 0;
        let ratingCount = 0;
        let worstRoom = null;

        rooms.forEach((room) => {
            const count = Number(room.rating_count) || 0;

            if (count <= 0 || room.avg_ew_score === null || room.avg_ew_score === undefined) {
                return;
            }

            const average = Number(room.avg_ew_score);

            weightedTotal += average * count;
            ratingCount += count;

            if (worstRoom === null || average > Number(worstRoom.avg_ew_score)) {
                worstRoom = room;
            }
        });

        return {
            score: ratingCount > 0 ? Math.round((weightedTotal / ratingCount) * 100) / 100 : null,
            count: ratingCount,
            worstRoom
        };
    }

    function updateStatus(message) {
        const status = $('mapStatus');

        if (status) {
            status.textContent = message;
        }
    }

    function showToast(message, variant = 'dark') {
        const container = $('toastContainer');

        if (!container) {
            return;
        }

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

    function renderMarkers() {
        cluster.clearLayers();
        state.markers.clear();

        let shown = 0;

        state.locations.forEach((location) => {
            const rooms = filteredRooms(location);
            const overall = computeOverall(rooms);

            if (state.filterType !== 'all' && rooms.length === 0) {
                return;
            }

            if (state.hideUnrated && overall.count === 0) {
                return;
            }

            const marker = L.marker([location.latitude, location.longitude], {
                icon: pinIcon(overall.score),
                title: location.location_name,
                alt: `${location.location_name}: ${overall.score === null ? 'unrated' : `${overall.score.toFixed(1)} out of 10`}`
            });

            marker.bindTooltip(
                `<strong>${escapeHtml(location.location_name)}</strong><br>${overall.score === null ? 'Unrated' : `${overall.score.toFixed(1)} / 10 ew`}`,
                { direction: 'top', offset: [0, -14] }
            );

            marker.on('click', () => selectLocation(location.location_id));

            cluster.addLayer(marker);
            state.markers.set(location.location_id, marker);
            shown += 1;
        });

        updateStatus(`${shown} location${shown === 1 ? '' : 's'} shown`);
    }

    function renderPanel() {
        const location = state.locations.find((item) => item.location_id === state.selectedId);

        if (!location) {
            closePanel();
            return;
        }

        const rooms = filteredRooms(location);
        const overall = computeOverall(rooms);
        const filterLabel = state.filterType === 'all'
            ? 'all rooms'
            : `${ROOM_LABELS[state.filterType] || state.filterType} room`;

        $('panelTitle').textContent = location.location_name;

        const subtitleParts = [location.location_address, location.location_category, filterLabel]
            .filter(Boolean);

        $('panelSubtitle').textContent = subtitleParts.join(' · ');

        let html = '';

        if (location.location_description) {
            html += `<p class="text-muted">${escapeHtml(location.location_description)}</p>`;
        }

        const scoreText = overall.score === null ? '—' : overall.score.toFixed(1);
        const worstText = overall.worstRoom
            ? `Worst: ${escapeHtml(ROOM_LABELS[overall.worstRoom.room_type] || overall.worstRoom.room_type)} at ${Number(overall.worstRoom.avg_ew_score).toFixed(1)}`
            : 'No ratings yet. Be the first to suffer.';

        html += `
            <div class="d-flex align-items-end gap-2 mb-3">
                <div class="display-6 fw-bold" style="color:${scoreColor(overall.score)}">${scoreText}</div>
                <div class="pb-2">
                    <div class="fw-semibold">${overall.score === null ? 'Unrated' : 'out of 10 ew'}</div>
                    <div class="small text-muted">${overall.count} rating${overall.count === 1 ? '' : 's'} · ${worstText}</div>
                </div>
            </div>
        `;

        if (rooms.length === 0) {
            html += `<div class="alert alert-secondary mb-0">No ${escapeHtml(filterLabel)} listed for this location yet.</div>`;
        } else {
            rooms.forEach((room) => {
                const hasRating = Number(room.rating_count) > 0 && room.avg_ew_score !== null;
                const roomScore = hasRating ? Number(room.avg_ew_score) : null;
                const roomScoreText = roomScore === null ? '—' : roomScore.toFixed(1);
                const details = [room.room_floor, room.room_label].filter(Boolean).join(' · ');
                const note = room.latest_note
                    ? `<p class="room-note">“${escapeHtml(room.latest_note)}”</p>`
                    : '';
                const rateLabel = READ_ONLY ? 'Sign in to rate this room' : 'Rate this room';

                html += `
                    <button type="button" class="room-card" data-room-id="${Number(room.comfort_room_id)}">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="room-type">${escapeHtml(ROOM_LABELS[room.room_type] || room.room_type)}</div>
                                ${details ? `<div class="small text-muted">${escapeHtml(details)}</div>` : ''}
                            </div>
                            <div class="text-end">
                                <div class="room-score" style="color:${scoreColor(roomScore)}">${roomScoreText}</div>
                                <div class="small text-muted">${hasRating ? `${Number(room.rating_count)} rating${Number(room.rating_count) === 1 ? '' : 's'}` : 'unrated'}</div>
                            </div>
                        </div>
                        ${note}
                        <div class="small text-muted mt-2">Last rated ${escapeHtml(formatDate(room.last_rated_at))}</div>
                        <span class="btn btn-sm btn-outline-dark mt-2">${rateLabel}</span>
                    </button>
                `;
            });
        }

        panelContent.innerHTML = html;
    }

    function selectLocation(locationId) {
        const location = state.locations.find((item) => item.location_id === locationId);

        if (!location) {
            return;
        }

        state.selectedId = locationId;
        renderPanel();
        panel.classList.add('open');
        panel.setAttribute('aria-hidden', 'false');
    }

    function closePanel() {
        state.selectedId = null;
        panel.classList.remove('open');
        panel.setAttribute('aria-hidden', 'true');
    }

    function updateScoreHint() {
        const score = Number($('ewScore').value);

        $('ewScoreValue').textContent = String(score);
        $('ewScoreHint').textContent = SCORE_HINTS[score] || '';
    }

    function showFormError(message) {
        const box = $('ratingError');

        box.textContent = message;
        box.classList.remove('d-none');
    }

    function hideFormError() {
        const box = $('ratingError');

        box.textContent = '';
        box.classList.add('d-none');
    }

    function setSubmitting(isSubmitting) {
        const button = $('ratingSubmitBtn');

        button.disabled = isSubmitting;
        button.textContent = isSubmitting ? 'Submitting…' : 'Submit rating';
    }

    function showSignInPrompt() {
        const promptElement = $('signInPrompt');

        if (promptElement && window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(promptElement).show();
            return;
        }

        window.location.href = LOGIN_URL;
    }

    function openRatingModal(roomId) {
        const location = state.locations.find((item) => item.location_id === state.selectedId);

        if (!location) {
            return;
        }

        const room = (location.rooms || []).find((item) => Number(item.comfort_room_id) === Number(roomId));

        if (!room) {
            return;
        }

        ratingForm.reset();
        hideFormError();
        setSubmitting(false);

        $('ratingRoomId').value = String(room.comfort_room_id);
        $('ratingModalTitle').textContent = `Rate the ${ROOM_LABELS[room.room_type] || 'comfort'} room`;

        const subtitle = [location.location_name, room.room_floor, room.room_label]
            .filter(Boolean)
            .join(' · ');

        $('ratingModalSubtitle').textContent = subtitle;
        $('noteCount').textContent = '0 / 560';
        updateScoreHint();

        ratingModal.show();
    }

    function applyRoomUpdate(updatedRoom) {
        const roomId = Number(updatedRoom.comfort_room_id);

        state.locations.some((location) => {
            const room = (location.rooms || []).find((item) => Number(item.comfort_room_id) === roomId);

            if (!room) {
                return false;
            }

            room.avg_ew_score = updatedRoom.avg_ew_score;
            room.rating_count = updatedRoom.rating_count;
            room.last_rated_at = updatedRoom.last_rated_at;

            if (updatedRoom.latest_note !== null && updatedRoom.latest_note !== undefined) {
                room.latest_note = updatedRoom.latest_note;
            }

            return true;
        });

        renderMarkers();

        if (state.selectedId) {
            renderPanel();
        }
    }

    async function loadLocations() {
        if (loadController) {
            loadController.abort();
        }

        loadController = new AbortController();

        const bounds = map.getBounds();
        const params = new URLSearchParams({
            south: bounds.getSouth(),
            west: bounds.getWest(),
            north: bounds.getNorth(),
            east: bounds.getEast()
        });

        updateStatus('Loading pins…');

        try {
            const response = await fetch(`${API_BASE}/locations.php?${params.toString()}`, {
                method: 'GET',
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: loadController.signal
            });

            if (response.status === 401) {
                window.location.href = `${APP_BASE}/index.php`;
                return;
            }

            const data = await response.json().catch(() => null);

            if (!response.ok || !data || !data.ok) {
                throw new Error((data && data.error) || 'Could not load locations.');
            }

            state.locations = data.locations || [];

            const selectedStillExists = state.selectedId !== null
                && state.locations.some((location) => location.location_id === state.selectedId);

            if (!selectedStillExists) {
                state.selectedId = null;
                panel.classList.remove('open');
                panel.setAttribute('aria-hidden', 'true');
            } else {
                renderPanel();
            }

            renderMarkers();
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            updateStatus('Could not load pins.');
            showToast(error.message || 'Could not load locations.', 'danger');
        }
    }

    panelContent.addEventListener('click', (event) => {
        const card = event.target.closest('[data-room-id]');

        if (!card) {
            return;
        }

        if (READ_ONLY) {
            showSignInPrompt();
            return;
        }

        openRatingModal(Number(card.dataset.roomId));
    });

    $('panelClose').addEventListener('click', closePanel);

    $('filterRoomType').addEventListener('change', (event) => {
        state.filterType = event.target.value;
        renderMarkers();

        if (state.selectedId) {
            const location = state.locations.find((item) => item.location_id === state.selectedId);

            if (!location) {
                closePanel();
            } else if (state.filterType !== 'all' && filteredRooms(location).length === 0) {
                closePanel();
            } else {
                renderPanel();
            }
        }
    });

    $('filterHideUnrated').addEventListener('change', (event) => {
        state.hideUnrated = event.target.checked;
        renderMarkers();

        if (state.hideUnrated && state.selectedId) {
            const location = state.locations.find((item) => item.location_id === state.selectedId);

            if (!location || computeOverall(filteredRooms(location)).count === 0) {
                closePanel();
            }
        }
    });

    $('locateBtn').addEventListener('click', () => {
        if (!navigator.geolocation) {
            showToast('Geolocation is not available in this browser.', 'secondary');
            return;
        }

        navigator.geolocation.getCurrentPosition(
            (position) => {
                map.setView([position.coords.latitude, position.coords.longitude], 15);
            },
            () => {
                showToast('Could not get your location. The restrooms remain hidden.', 'secondary');
            },
            { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 }
        );
    });

    $('ewScore').addEventListener('input', updateScoreHint);

    $('ratingNote').addEventListener('input', (event) => {
        $('noteCount').textContent = `${event.target.value.length} / 560`;
    });

    ratingForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        const roomId = Number($('ratingRoomId').value);
        const ewScore = Number($('ewScore').value);
        const note = $('ratingNote').value.trim();

        if (!roomId || !Number.isInteger(ewScore) || ewScore < 1 || ewScore > 10) {
            showFormError('Pick a score from 1 to 10.');
            return;
        }

        if (note.length > 560) {
            showFormError('Keep the note to 560 characters or fewer.');
            return;
        }

        const payload = {
            comfort_room_id: roomId,
            ew_score: ewScore,
            has_soap: $('hasSoap').checked,
            has_tissue: $('hasTissue').checked,
            odor_level: $('odorLevel').value || null,
            cleanliness_level: $('cleanlinessLevel').value || null,
            rating_note: note || null
        };

        hideFormError();
        setSubmitting(true);

        try {
            const response = await fetch(`${API_BASE}/ratings.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN
                },
                body: JSON.stringify(payload)
            });

            if (response.status === 401) {
                window.location.href = `${APP_BASE}/index.php`;
                return;
            }

            const data = await response.json().catch(() => null);

            if (!response.ok || !data || !data.ok) {
                throw new Error((data && data.error) || 'The rating could not be saved.');
            }

            applyRoomUpdate(data.room);
            ratingModal.hide();
            showToast('Rating submitted. The map is now slightly more honest.', 'success');
        } catch (error) {
            showFormError(error.message || 'The rating could not be saved.');
        } finally {
            setSubmitting(false);
        }
    });

    map.on('moveend', () => {
        window.clearTimeout(loadTimer);
        loadTimer = window.setTimeout(loadLocations, 250);
    });

    updateScoreHint();
    loadLocations();
})();
