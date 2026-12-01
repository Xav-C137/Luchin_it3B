<?php
require_once __DIR__ . '/../../config/config.php';

requireRole('user');

$csrfToken = generateCsrfToken();
$username = $_SESSION['user_username'] ?? 'user';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ew Factor — Map</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous">
    <link href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" rel="stylesheet" integrity="sha384-pmjIAcz2bAn0xukfxADbZIb3t8oRT9Sv0rvO+BR5Csr6Dhqq+nZs59P0pPKQJkEV" crossorigin="anonymous">
    <link href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" rel="stylesheet" integrity="sha384-wgw+aLYNQ7dlhK47ZPK7FRACiq7ROZwgFNg0m04avm4CaXS+Z9Y7nMu8yNjBKYC+" crossorigin="anonymous">
    <link href="<?= BASE_URL ?>/assets/css/app.css" rel="stylesheet">
</head>
<body class="ew-body d-flex flex-column vh-100">

<nav class="navbar navbar-expand navbar-dark bg-dark ew-navbar">
    <div class="container-fluid">
        <span class="navbar-brand fw-bold mb-0">Ew Factor<span class="text-warning">.</span></span>
        <span class="d-none d-lg-inline text-secondary small">Public comfort rooms, honestly reviewed.</span>
        <div class="ms-auto d-flex align-items-center gap-3">
            <span class="text-light small">@<?= htmlspecialchars($username) ?></span>
            <a class="btn btn-sm btn-outline-light" href="<?= BASE_URL ?>/auth/signout.php">Sign out</a>
        </div>
    </div>
</nav>

<main class="map-shell">
    <div id="map" role="region" aria-label="Map of comfort room locations"></div>

    <div class="map-toolbar card shadow-sm">
        <div class="card-body py-2 px-3 d-flex flex-wrap gap-2 align-items-center">
            <label class="small fw-semibold mb-0" for="filterRoomType">Room</label>
            <select id="filterRoomType" class="form-select form-select-sm w-auto">
                <option value="all">All rooms</option>
                <option value="mens">Men's</option>
                <option value="womens">Women's</option>
                <option value="all_gender">All-gender</option>
                <option value="family">Family</option>
            </select>

            <div class="form-check form-switch mb-0 ms-1">
                <input class="form-check-input" type="checkbox" role="switch" id="filterHideUnrated">
                <label class="form-check-label small" for="filterHideUnrated">Hide unrated</label>
            </div>

            <button type="button" class="btn btn-sm btn-outline-dark" id="locateBtn">Near me</button>
        </div>
    </div>

    <div class="map-status badge text-bg-dark" id="mapStatus" aria-live="polite">Loading pins…</div>

    <div class="map-legend card shadow-sm" aria-hidden="true">
        <div class="d-flex flex-wrap gap-2 align-items-center small">
            <span><span class="legend-dot" style="background:#2e7d32"></span>1–2</span>
            <span><span class="legend-dot" style="background:#7cb342"></span>3–4</span>
            <span><span class="legend-dot" style="background:#f9a825"></span>5–6</span>
            <span><span class="legend-dot" style="background:#ef6c00"></span>7–8</span>
            <span><span class="legend-dot" style="background:#c62828"></span>9–10</span>
            <span><span class="legend-dot" style="background:#6c757d"></span>Unrated</span>
        </div>
    </div>

    <aside class="location-panel shadow" id="locationPanel" aria-hidden="true" aria-label="Location details">
        <div class="panel-header d-flex justify-content-between align-items-start gap-2 p-3 border-bottom">
            <div>
                <h2 class="h5 mb-0" id="panelTitle">Location</h2>
                <div class="small text-muted" id="panelSubtitle"></div>
            </div>
            <button type="button" class="btn-close" id="panelClose" aria-label="Close details"></button>
        </div>
        <div class="p-3" id="panelContent"></div>
    </aside>
</main>

<div class="modal fade" id="ratingModal" tabindex="-1" aria-labelledby="ratingModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="ratingForm" novalidate>
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title h5" id="ratingModalTitle">Rate this restroom</h2>
                        <div class="small text-muted" id="ratingModalSubtitle"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <div class="alert alert-danger d-none" id="ratingError" role="alert"></div>

                    <input type="hidden" id="ratingRoomId">

                    <label for="ewScore" class="form-label d-flex justify-content-between align-items-center">
                        <span class="fw-semibold">How ew is it? <span class="text-muted fw-normal">(1 = fine, 10 = flee)</span></span>
                        <span><span class="badge text-bg-dark" id="ewScoreValue">5</span> / 10</span>
                    </label>
                    <input type="range" class="form-range" id="ewScore" min="1" max="10" step="1" value="5">
                    <div class="form-text mb-3" id="ewScoreHint"></div>

                    <fieldset class="mb-3">
                        <legend class="form-label fs-6 fw-semibold">Practical checks</legend>

                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="hasSoap">
                            <label class="form-check-label" for="hasSoap">Soap was present</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="hasTissue">
                            <label class="form-check-label" for="hasTissue">Tissue was present</label>
                        </div>

                        <div class="row g-2 mt-2">
                            <div class="col-6">
                                <label class="form-label small" for="odorLevel">Odor</label>
                                <select class="form-select form-select-sm" id="odorLevel">
                                    <option value="">Not sure</option>
                                    <option value="1">1 — barely there</option>
                                    <option value="2">2 — noticeable</option>
                                    <option value="3">3 — unpleasant</option>
                                    <option value="4">4 — aggressive</option>
                                    <option value="5">5 — weaponized</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small" for="cleanlinessLevel">Cleanliness</label>
                                <select class="form-select form-select-sm" id="cleanlinessLevel">
                                    <option value="">Not sure</option>
                                    <option value="1">1 — spotless</option>
                                    <option value="2">2 — acceptable</option>
                                    <option value="3">3 — questionable</option>
                                    <option value="4">4 — regrettable</option>
                                    <option value="5">5 — biohazard</option>
                                </select>
                            </div>
                        </div>
                    </fieldset>

                    <label for="ratingNote" class="form-label">
                        Sarcastic note
                        <span class="text-muted fw-normal">(optional)</span>
                    </label>
                    <textarea class="form-control" id="ratingNote" rows="3" maxlength="560" placeholder="Deadpan observations welcome. Slurs and abuse are not."></textarea>
                    <div class="form-text d-flex justify-content-between">
                        <span>Keep it sharp, not cruel.</span>
                        <span id="noteCount">0 / 560</span>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-dark" id="ratingSubmitBtn">Submit rating</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastContainer"></div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous"></script>
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js" integrity="sha384-eXVCORTRlv4FUUgS/xmOyr66XBVraen8ATNLMESp92FKXLAMiKkerixTiBvXriZr" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>
<script>
    window.EW_CONFIG = {
        apiBase: <?= json_encode(BASE_URL . '/app/api', JSON_UNESCAPED_SLASHES) ?>,
        appBase: <?= json_encode(BASE_URL, JSON_UNESCAPED_SLASHES) ?>,
        csrfToken: <?= json_encode($csrfToken, JSON_UNESCAPED_SLASHES) ?>,
        username: <?= json_encode($username, JSON_UNESCAPED_UNICODE) ?>
    };
</script>
<script src="<?= BASE_URL ?>/assets/js/map.js"></script>
</body>
</html>
