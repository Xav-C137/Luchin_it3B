<?php
require_once __DIR__ . '/../../config/config.php';

requireRole('admin');

$section = $_GET['section'] ?? '';
$action  = $_GET['action'] ?? '';
$csrfToken = generateCsrfToken();

logActivity(   
    $pdo,
    $_SESSION['user_id'],
    $_SESSION['user_email'],
    'view_activity_logs',
    'success'
);

// Activity Logs Query #3
$stmt = $pdo->query("
    SELECT *
    FROM activity_logs
    ORDER BY activity_log_created_at DESC
");

$activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

// User Sessions Query #4
$stmt = $pdo->query("
    SELECT
        s.session_id,
        s.user_id,
        u.user_username,
        u.user_email,
        u.user_role,
        s.session_start,
        s.session_end,
        COALESCE(
            s.session_duration,
            TIMESTAMPDIFF(SECOND, s.session_start, NOW())
        ) AS duration_seconds
    FROM user_sessions s
    LEFT JOIN users u ON u.user_id = s.user_id
    ORDER BY s.session_start DESC
    LIMIT 500
");

$sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

function formatDuration($seconds): string {
    $seconds = max(0, (int) $seconds);

    return sprintf(
        '%02d:%02d:%02d',
        intdiv($seconds, 3600),
        intdiv($seconds % 3600, 60),
        $seconds % 60
    );
}

if ($action === 'export' && $section === 'activity-logs') {
    $stmt = $pdo->query("
        SELECT
            activity_log_id,
            user_id,
            user_email,
            activity_log_action,
            activity_log_status,
            activity_log_ip_address,
            activity_log_user_agent,
            activity_log_created_at
        FROM activity_logs
        ORDER BY activity_log_created_at DESC
    ");

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    logActivity(
        $pdo,
        $_SESSION['user_id'],
        $_SESSION['user_email'],
        'export_activity_logs',
        'success'
    );

    exportCsv('activity_logs', [
        'Record ID',
        'User ID',
        'User Email',
        'Action',
        'Status',
        'IP Address',
        'User Agent',
        'Date & Time'
    ], $rows);
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
</head>
<body class="container py-4">

    <h1>Welcome, Admin</h1>
    <a href="../../auth/signout.php">Sign Out</a>

    <ul class="nav nav-tabs my-3" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-logs" type="button">Activity logs</button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-sessions" type="button">User sessions</button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-pins" type="button">
                Comfort room pins
                <span class="badge text-bg-warning d-none" id="pendingPinsCount">0</span>
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-pin-changes" type="button">
                Pin changes
                <span class="badge text-bg-warning d-none" id="pendingChangesCount">0</span>
            </button>
        </li>
    </ul>

    <div class="tab-content">

        <!-- Activity logs -->
    <div class="d-flex justify-content-between align-items-center my-3">
    <h6 class="mb-0">Activity logs</h6>
    <a class="btn btn-sm btn-primary"
       href="index.php?section=activity-logs&amp;action=export">Export CSV</a>
</div>
        <div class="tab-pane fade show active" id="tab-logs">
            <div class="table-responsive">
                <table id="logsTable" class="table table-striped table-sm">
                    <thead>
                        <tr>
                            <th>Record ID</th>
                            <th>User ID</th>
                            <th>User Email</th>
                            <th>Action</th>
                            <th>Status</th>
                            <th>IP Address</th>
                            <th>User Agent</th>
                            <th>Date &amp; Time</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($activities as $activity): ?>
                        <tr>
                            <td><?= htmlspecialchars($activity['activity_log_id']) ?></td>
                            <td><?= htmlspecialchars($activity['user_id'] ?? '') ?></td>
                            <td><?= htmlspecialchars($activity['user_email'] ?? '') ?></td>
                            <td><?= htmlspecialchars($activity['activity_log_action']) ?></td>
                            <td><?= htmlspecialchars($activity['activity_log_status']) ?></td>
                            <td><?= htmlspecialchars($activity['activity_log_ip_address'] ?? '') ?></td>
                            <td><?= htmlspecialchars($activity['activity_log_user_agent'] ?? '') ?></td>
                            <td><?= htmlspecialchars($activity['activity_log_created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- User sessions -->
        <div class="tab-pane fade" id="tab-sessions">
            <div class="table-responsive">
                <table id="sessionsTable" class="table table-striped table-sm">
                    <thead>
                        <tr>
                            <th>Session ID</th>
                            <th>User</th>
                            <th>Role</th>
                            <th>Started</th>
                            <th>Ended</th>
                            <th>Duration</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($sessions as $s): ?>
                        <?php $open = $s['session_end'] === null; ?>
                        <tr>
                            <td><?= htmlspecialchars($s['session_id']) ?></td>
                            <td>
                                <?= htmlspecialchars($s['user_username'] ?? 'Deleted user') ?><br>
                                <small class="text-muted"><?= htmlspecialchars($s['user_email'] ?? '') ?></small>
                            </td>
                            <td><?= htmlspecialchars($s['user_role'] ?? '') ?></td>
                            <td><?= htmlspecialchars($s['session_start']) ?></td>
                            <td><?= $open ? '—' : htmlspecialchars($s['session_end']) ?></td>
                            <td><?= formatDuration($s['duration_seconds']) ?></td>
                            <td>
                                <span class="badge <?= $open ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= $open ? 'Active' : 'Ended' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Comfort room pins -->
        <div class="tab-pane fade" id="tab-pins">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 my-3">
                <div>
                    <h6 class="mb-0">Manager-submitted pins</h6>
                    <div class="small text-muted">
                        Approve a pin to publish it on the map, or deny it with a reason.
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <label class="small text-muted mb-0" for="pinsStatusFilter">Status</label>
                    <select class="form-select form-select-sm w-auto" id="pinsStatusFilter">
                        <option value="pending" selected>Pending review</option>
                        <option value="">All pins</option>
                        <option value="active">Active</option>
                        <option value="archived">Denied</option>
                        <option value="flagged">Flagged</option>
                    </select>
                    <button type="button" class="btn btn-sm btn-outline-dark" id="refreshPinsBtn">Refresh</button>
                </div>
            </div>

            <div id="pinsAlert"></div>

            <div class="table-responsive">
                <table class="table table-striped table-sm align-middle" id="pinsTable">
                    <thead>
                        <tr>
                            <th>Pin</th>
                            <th>Submitted by</th>
                            <th>Rooms</th>
                            <th>Status</th>
                            <th>Updated</th>
                            <th class="text-end">Review</th>
                        </tr>
                    </thead>
                    <tbody id="pinsTableBody">
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">Loading pins…</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pin change requests -->
        <div class="tab-pane fade" id="tab-pin-changes">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 my-3">
                <div>
                    <h6 class="mb-0">Manager changes to published pins</h6>
                    <div class="small text-muted">
                        Approve or deny edits and deletions before they affect the live pin.
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-dark" id="refreshChangesBtn">Refresh</button>
            </div>

            <div id="changesAlert"></div>

            <div class="table-responsive">
                <table class="table table-striped table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Pin</th>
                            <th>Manager</th>
                            <th>Proposed change</th>
                            <th>Submitted</th>
                            <th class="text-end">Review</th>
                        </tr>
                    </thead>
                    <tbody id="changesTableBody">
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">Loading change requests…</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <div class="modal fade" id="denyChangeModal" tabindex="-1" aria-labelledby="denyChangeModalTitle" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="denyChangeForm">
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="denyChangeModalTitle">Deny change</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger d-none" id="denyChangeError" role="alert"></div>
                        <input type="hidden" id="denyChangeRequestId">
                        <p class="small text-muted" id="denyChangeSummary"></p>
                        <label class="form-label" for="denyChangeReason">
                            Reason <span class="text-muted fw-normal">(optional, shown to the manager)</span>
                        </label>
                        <textarea class="form-control" id="denyChangeReason" rows="3" maxlength="500"
                                  placeholder="e.g. Keep the room label consistent with the campus naming."></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger" id="denyChangeSubmitBtn">Deny change</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="denyPinModal" tabindex="-1" aria-labelledby="denyPinModalTitle" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="denyPinForm">
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="denyPinModalTitle">Deny pin</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger d-none" id="denyPinError" role="alert"></div>
                        <input type="hidden" id="denyPinLocationId">
                        <p class="small text-muted" id="denyPinSummary"></p>
                        <label class="form-label" for="denyPinReason">
                            Reason <span class="text-muted fw-normal">(optional, shown to the manager)</span>
                        </label>
                        <textarea class="form-control" id="denyPinReason" rows="3" maxlength="500"
                                  placeholder="e.g. The pin is outside the campus boundary."></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger" id="denyPinSubmitBtn">Deny pin</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>
    <script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js"></script>
    <script>
        window.EW_ADMIN_CONFIG = {
            apiBase: <?= json_encode(BASE_URL . '/app/api', JSON_UNESCAPED_SLASHES) ?>,
            appBase: <?= json_encode(BASE_URL, JSON_UNESCAPED_SLASHES) ?>,
            csrfToken: <?= json_encode($csrfToken, JSON_UNESCAPED_SLASHES) ?>
        };
    </script>
    <script src="<?= BASE_URL ?>/assets/js/admin-pins.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/admin-pin-changes.js"></script>
    <script>
        const logsTable     = new DataTable('#logsTable',     { pageLength: 25, order: [] });
        const sessionsTable = new DataTable('#sessionsTable', { pageLength: 25, order: [] });

        // Re-fit columns when a tab becomes visible
        document.querySelectorAll('button[data-bs-toggle="tab"]').forEach(btn => {
            btn.addEventListener('shown.bs.tab', () => {
                logsTable.columns.adjust();
                sessionsTable.columns.adjust();
            });
        });
    </script>
</body>
</html>
