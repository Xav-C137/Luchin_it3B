<?php
require_once __DIR__ . '/../../config/config.php';

requireRole('manager');

logActivity(
    $pdo,
    $_SESSION['user_id'],
    $_SESSION['user_email'],
    'view_manager_dashboard',
    'success'
);

$csrfToken = generateCsrfToken();
$username = $_SESSION['user_username'] ?? 'manager';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ew Factor — Manager Pins</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link href="<?= BASE_URL ?>/assets/css/app.css" rel="stylesheet">
    <style>
        body {
            background: var(--ew-paper);
            color: var(--ew-ink);
        }

        .pin-table td,
        .pin-table th {
            vertical-align: middle;
        }

        .room-editor-row {
            border: 1px solid var(--ew-line);
            border-radius: 0.65rem;
            padding: 0.75rem;
            background: #fbfaf7;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand navbar-dark bg-dark ew-navbar">
    <div class="container-fluid">
        <span class="navbar-brand fw-bold mb-0">Ew Factor<span class="text-warning">.</span></span>
        <span class="d-none d-lg-inline text-secondary small">Manager · comfort room pins</span>
        <div class="ms-auto d-flex align-items-center gap-3">
            <span class="text-light small">@<?= htmlspecialchars($username) ?></span>
            <a class="btn btn-sm btn-outline-light" href="<?= BASE_URL ?>/auth/signout.php">Sign out</a>
        </div>
    </div>
</nav>

<main class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="h3 mb-1">Comfort room pins</h1>
            <p class="text-muted mb-0">
                Add a pin for a school restroom. New pins stay pending until an administrator approves them.
            </p>
        </div>
        <button type="button" class="btn btn-dark" id="addPinBtn">Add pin</button>
    </div>

    <div id="pinAlert"></div>

    <div class="card shadow-sm">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-semibold">My pins</span>
            <button type="button" class="btn btn-sm btn-outline-dark" id="refreshPinsBtn">Refresh</button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover pin-table mb-0">
                <thead>
                    <tr>
                        <th>Pin</th>
                        <th>Category</th>
                        <th>Address</th>
                        <th>Rooms</th>
                        <th>Status</th>
                        <th>Updated</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="pinsTableBody">
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Loading pins…</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</main>

<div class="modal fade" id="pinModal" tabindex="-1" aria-labelledby="pinModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form id="pinForm" novalidate>
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title h5" id="pinModalTitle">Add comfort room pin</h2>
                        <div class="small text-muted" id="pinModalSubtitle">
                            Saves as pending for administrator review.
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <div class="alert alert-danger d-none" id="pinFormError" role="alert"></div>

                    <input type="hidden" id="pinLocationId">

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="locationName">Pin name</label>
                            <input class="form-control" id="locationName" maxlength="120" required
                                   placeholder="e.g. NBSC Main Building Restrooms">
                        </div>

                        <div class="col-md-5">
                            <label class="form-label" for="locationCategory">Category</label>
                            <select class="form-select" id="locationCategory">
                                <option value="school">School</option>
                                <option value="mall">Mall</option>
                                <option value="park">Park</option>
                                <option value="transport">Transport</option>
                                <option value="government">Government</option>
                                <option value="office">Office</option>
                                <option value="other">Other</option>
                            </select>
                        </div>

                        <div class="col-md-7">
                            <label class="form-label" for="locationAddress">Address / campus location</label>
                            <input class="form-control" id="locationAddress" maxlength="255" required
                                   placeholder="e.g. Northern Bukidnon State College, Manolo Fortich">
                        </div>

                        <div class="col-12">
                            <label class="form-label" for="locationDescription">
                                Description <span class="text-muted fw-normal">(optional)</span>
                            </label>
                            <textarea class="form-control" id="locationDescription" rows="2" maxlength="500"
                                      placeholder="What should users know before visiting?"></textarea>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="locationLatitude">Latitude</label>
                            <input type="number" step="any" class="form-control" id="locationLatitude"
                                   min="-90" max="90" required value="8.360105">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="locationLongitude">Longitude</label>
                            <input type="number" step="any" class="form-control" id="locationLongitude"
                                   min="-180" max="180" required value="124.868165">
                        </div>
                    </div>

                    <hr class="my-4">

                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <h3 class="h6 mb-0">Comfort rooms</h3>
                            <div class="small text-muted">At least one room is required.</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-dark" id="addRoomBtn">Add room</button>
                    </div>

                    <div id="roomEditor" class="d-grid gap-2"></div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-dark" id="pinSubmitBtn">Save pin</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastContainer"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>
<script>
    window.EW_MANAGER_CONFIG = {
        apiBase: <?= json_encode(BASE_URL . '/app/api', JSON_UNESCAPED_SLASHES) ?>,
        appBase: <?= json_encode(BASE_URL, JSON_UNESCAPED_SLASHES) ?>,
        csrfToken: <?= json_encode($csrfToken, JSON_UNESCAPED_SLASHES) ?>
    };
</script>
<script src="<?= BASE_URL ?>/assets/js/manager-pins.js"></script>
</body>
</html>
