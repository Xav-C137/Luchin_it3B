<?php
/**
 * Admin review of manager-created comfort-room pins.
 *
 * Managers create pins with `location_status = 'pending'`. Administrators
 * approve them (status becomes `active`) or deny them (status becomes
 * `archived`), and every decision is written to `moderation_actions`.
 */

require_once __DIR__ . '/_bootstrap.php';

requireApiLogin();
requireApiRole(['admin']);

$adminId = (int) $_SESSION['user_id'];
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

function adminPinRooms(PDO $pdo, array $locationIds): array
{
    if ($locationIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($locationIds), '?'));
    $stmt = $pdo->prepare("
        SELECT
            comfort_room_id,
            location_id,
            room_type,
            room_label,
            room_floor,
            room_status,
            avg_ew_score,
            rating_count,
            last_rated_at
        FROM comfort_rooms
        WHERE location_id IN ({$placeholders})
        ORDER BY location_id, FIELD(room_type, 'mens', 'womens', 'all_gender', 'family'), room_label
    ");
    $stmt->execute(array_values($locationIds));

    $grouped = [];

    foreach ($stmt->fetchAll() as $room) {
        $grouped[(int) $room['location_id']][] = [
            'comfort_room_id' => (int) $room['comfort_room_id'],
            'room_type'       => $room['room_type'],
            'room_label'      => $room['room_label'],
            'room_floor'      => $room['room_floor'],
            'room_status'     => $room['room_status'],
            'avg_ew_score'    => $room['avg_ew_score'] !== null ? (float) $room['avg_ew_score'] : null,
            'rating_count'    => (int) $room['rating_count'],
            'last_rated_at'   => $room['last_rated_at'],
        ];
    }

    return $grouped;
}

function adminPinShape(array $row, array $rooms): array
{
    return [
        'location_id'          => (int) $row['location_id'],
        'location_name'        => $row['location_name'],
        'location_slug'        => $row['location_slug'],
        'location_description' => $row['location_description'],
        'location_address'     => $row['location_address'],
        'location_category'    => $row['location_category'],
        'latitude'             => (float) $row['latitude'],
        'longitude'            => (float) $row['longitude'],
        'location_status'      => $row['location_status'],
        'created_by'           => $row['created_by'] !== null ? (int) $row['created_by'] : null,
        'created_by_username'  => $row['created_by_username'] ?? null,
        'rejection_reason'     => $row['rejection_reason'] ?? null,
        'created_at'           => $row['created_at'],
        'updated_at'           => $row['updated_at'],
        'rooms'                => $rooms,
    ];
}

function adminPinFetchOne(PDO $pdo, int $locationId): ?array
{
    $stmt = $pdo->prepare("
        SELECT
            l.*,
            u.user_username AS created_by_username,
            (
                SELECT ma.action_reason
                FROM moderation_actions ma
                WHERE ma.location_id = l.location_id
                  AND ma.action_type = 'reject_location'
                ORDER BY ma.created_at DESC, ma.moderation_action_id DESC
                LIMIT 1
            ) AS rejection_reason
        FROM locations l
        LEFT JOIN users u ON u.user_id = l.created_by
        WHERE l.location_id = :location_id
        LIMIT 1
    ");
    $stmt->execute(['location_id' => $locationId]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $rooms = adminPinRooms($pdo, [$locationId]);

    return adminPinShape($row, $rooms[$locationId] ?? []);
}

switch ($method) {
    case 'GET':
        $status = $_GET['status'] ?? '';

        $sql = "
            SELECT
                l.*,
                u.user_username AS created_by_username,
                (
                    SELECT ma.action_reason
                    FROM moderation_actions ma
                    WHERE ma.location_id = l.location_id
                      AND ma.action_type = 'reject_location'
                    ORDER BY ma.created_at DESC, ma.moderation_action_id DESC
                    LIMIT 1
                ) AS rejection_reason
            FROM locations l
            LEFT JOIN users u ON u.user_id = l.created_by
        ";

        $params = [];

        if (in_array($status, ['pending', 'active', 'flagged', 'archived'], true)) {
            $sql .= ' WHERE l.location_status = :status ';
            $params['status'] = $status;
        }

        $sql .= "
            ORDER BY FIELD(l.location_status, 'pending', 'active', 'flagged', 'archived'),
                     l.updated_at DESC,
                     l.location_id DESC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $rows = $stmt->fetchAll();
        $roomsByLocation = adminPinRooms($pdo, array_map(
            static fn (array $row): int => (int) $row['location_id'],
            $rows
        ));

        $pins = array_map(
            static fn (array $row): array => adminPinShape($row, $roomsByLocation[(int) $row['location_id']] ?? []),
            $rows
        );

        $counts = [
            'total'    => 0,
            'pending'  => 0,
            'active'   => 0,
            'flagged'  => 0,
            'archived' => 0,
        ];

        foreach ($pdo->query('SELECT location_status, COUNT(*) AS total FROM locations GROUP BY location_status')->fetchAll() as $countRow) {
            $statusKey = $countRow['location_status'];
            $counts[$statusKey] = (int) $countRow['total'];
            $counts['total'] += (int) $countRow['total'];
        }

        jsonResponse([
            'ok'     => true,
            'pins'   => $pins,
            'counts' => $counts,
        ]);

    case 'POST':
        requireApiCsrf();

        $input = apiInput();

        $locationId = filter_var(
            $input['location_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($locationId === false) {
            jsonError('Choose a valid pin.');
        }

        $action = (string) ($input['action'] ?? '');
        $reason = trim((string) ($input['reason'] ?? ''));

        if (!in_array($action, ['approve', 'reject'], true)) {
            jsonError('Choose whether to approve or deny this pin.');
        }

        if (function_exists('mb_strlen') ? mb_strlen($reason) > 500 : strlen($reason) > 500) {
            jsonError('The reason must be 500 characters or fewer.');
        }

        $stmt = $pdo->prepare("
            SELECT location_id, location_name, location_status
            FROM locations
            WHERE location_id = :location_id
            LIMIT 1
        ");
        $stmt->execute(['location_id' => $locationId]);
        $location = $stmt->fetch();

        if (!$location) {
            jsonError('That pin does not exist.', 404);
        }

        if (!in_array($location['location_status'], ['pending', 'flagged'], true)) {
            jsonError('Only pending pins can be reviewed.', 409);
        }

        $nextStatus = $action === 'approve' ? 'active' : 'archived';
        $moderationType = $action === 'approve' ? 'approve_location' : 'reject_location';

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare("
                UPDATE locations
                SET location_status = :location_status
                WHERE location_id = :location_id
                  AND location_status IN ('pending', 'flagged')
            ");
            $stmt->execute([
                'location_status' => $nextStatus,
                'location_id'     => $locationId,
            ]);

            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                jsonError('That pin was already reviewed. Refresh and try again.', 409);
            }

            if ($action === 'approve') {
                $stmt = $pdo->prepare("
                    UPDATE comfort_rooms
                    SET room_status = 'active'
                    WHERE location_id = :location_id
                      AND room_status IN ('closed', 'maintenance')
                ");
                $stmt->execute(['location_id' => $locationId]);
            }

            $stmt = $pdo->prepare("
                INSERT INTO moderation_actions (
                    admin_id,
                    location_id,
                    action_type,
                    action_reason
                ) VALUES (
                    :admin_id,
                    :location_id,
                    :action_type,
                    :action_reason
                )
            ");
            $stmt->execute([
                'admin_id'      => $adminId,
                'location_id'   => $locationId,
                'action_type'   => $moderationType,
                'action_reason' => $reason !== '' ? $reason : null,
            ]);

            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $error;
        }

        logActivity(
            $pdo,
            $adminId,
            $_SESSION['user_email'] ?? null,
            $action === 'approve' ? 'approve_comfort_room_pin' : 'reject_comfort_room_pin',
            'success'
        );

        jsonResponse([
            'ok'  => true,
            'pin' => adminPinFetchOne($pdo, $locationId),
        ]);

    default:
        header('Allow: GET, POST');
        jsonError('Method not allowed.', 405);
}
