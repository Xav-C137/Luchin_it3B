<?php
/**
 * Manager comfort-room pins.
 *
 * A "pin" is a row in `locations`; its comfort rooms live in `comfort_rooms`.
 * Managers may create pins, which stay `pending` until an administrator
 * approves them. Managers can edit pins they created (or are assigned to)
 * and delete them.
 */

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../functions/pins.php';

requireApiLogin();
requireApiRole(['manager']);

$managerId = (int) $_SESSION['user_id'];
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

function pinFindManageable(PDO $pdo, int $managerId, int $locationId): ?array
{
    $stmt = $pdo->prepare("
        SELECT
            l.*,
            u.user_username AS created_by_username,
            a.assignment_id,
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
        LEFT JOIN location_manager_assignments a
            ON a.location_id = l.location_id
           AND a.manager_id = :assigned_manager_id
           AND a.assignment_status = 'approved'
        WHERE l.location_id = :location_id
          AND (l.created_by = :created_manager_id OR a.assignment_id IS NOT NULL)
        LIMIT 1
    ");

    $stmt->execute([
        'assigned_manager_id' => $managerId,
        'location_id'         => $locationId,
        'created_manager_id'  => $managerId,
    ]);

    $row = $stmt->fetch();

    return $row ?: null;
}

function pinFetchRooms(PDO $pdo, array $locationIds): array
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

function pinFetchPendingRequests(PDO $pdo, array $locationIds): array
{
    if ($locationIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($locationIds), '?'));
    $stmt = $pdo->prepare("
        SELECT request_id, location_id, request_type, request_payload, created_at
        FROM location_change_requests
        WHERE location_id IN ({$placeholders})
          AND request_status = 'pending'
        ORDER BY location_id, request_id DESC
    ");
    $stmt->execute(array_values($locationIds));

    $grouped = [];

    foreach ($stmt->fetchAll() as $request) {
        $locationId = (int) $request['location_id'];

        if (isset($grouped[$locationId])) {
            continue;
        }

        $payload = null;

        if ($request['request_payload'] !== null && $request['request_payload'] !== '') {
            $decoded = json_decode((string) $request['request_payload'], true);

            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $grouped[$locationId] = [
            'request_id'     => (int) $request['request_id'],
            'request_type'   => $request['request_type'],
            'request_status' => 'pending',
            'payload'        => $payload,
            'created_at'     => $request['created_at'],
        ];
    }

    return $grouped;
}

function pinFetchLatestChanges(PDO $pdo, array $locationIds): array
{
    if ($locationIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($locationIds), '?'));
    $stmt = $pdo->prepare("
        SELECT
            r.location_id,
            r.request_id,
            r.request_type,
            r.request_status,
            r.review_note,
            r.reviewed_at
        FROM location_change_requests r
        JOIN (
            SELECT location_id, MAX(request_id) AS latest_request_id
            FROM location_change_requests
            WHERE location_id IN ({$placeholders})
            GROUP BY location_id
        ) latest ON latest.latest_request_id = r.request_id
    ");
    $stmt->execute(array_values($locationIds));

    $grouped = [];

    foreach ($stmt->fetchAll() as $request) {
        $grouped[(int) $request['location_id']] = [
            'request_id'     => (int) $request['request_id'],
            'request_type'   => $request['request_type'],
            'request_status' => $request['request_status'],
            'review_note'    => $request['review_note'] ?? null,
            'reviewed_at'    => $request['reviewed_at'] ?? null,
        ];
    }

    return $grouped;
}

function pinUpsertChangeRequest(PDO $pdo, int $locationId, int $managerId, string $type, ?array $payload): int
{
    $payloadJson = $payload === null
        ? null
        : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $stmt = $pdo->prepare("
        SELECT request_id
        FROM location_change_requests
        WHERE location_id = :location_id
          AND request_status = 'pending'
        ORDER BY request_id DESC
        LIMIT 1
    ");
    $stmt->execute(['location_id' => $locationId]);
    $existing = $stmt->fetch();

    if ($existing) {
        $requestId = (int) $existing['request_id'];

        $stmt = $pdo->prepare("
            UPDATE location_change_requests SET
                manager_id = :manager_id,
                request_type = :request_type,
                request_payload = :request_payload,
                reviewed_by = NULL,
                reviewed_at = NULL,
                review_note = NULL
            WHERE request_id = :request_id
        ");
        $stmt->execute([
            'manager_id'      => $managerId,
            'request_type'    => $type,
            'request_payload' => $payloadJson,
            'request_id'      => $requestId,
        ]);

        return $requestId;
    }

    $stmt = $pdo->prepare("
        INSERT INTO location_change_requests (
            location_id,
            manager_id,
            request_type,
            request_payload,
            request_status
        ) VALUES (
            :location_id,
            :manager_id,
            :request_type,
            :request_payload,
            'pending'
        )
    ");
    $stmt->execute([
        'location_id'     => $locationId,
        'manager_id'      => $managerId,
        'request_type'    => $type,
        'request_payload' => $payloadJson,
    ]);

    return (int) $pdo->lastInsertId();
}

function pinShape(array $row, array $rooms, ?array $pendingRequest = null, ?array $latestChange = null): array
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
        'pending_request'      => $pendingRequest,
        'latest_change'        => $latestChange,
        'created_at'           => $row['created_at'],
        'updated_at'           => $row['updated_at'],
        'rooms'                => $rooms,
    ];
}

function pinFetchOne(PDO $pdo, int $managerId, int $locationId): ?array
{
    $row = pinFindManageable($pdo, $managerId, $locationId);

    if (!$row) {
        return null;
    }

    $rooms = pinFetchRooms($pdo, [$locationId]);
    $pending = pinFetchPendingRequests($pdo, [$locationId]);
    $latest = pinFetchLatestChanges($pdo, [$locationId]);

    return pinShape(
        $row,
        $rooms[$locationId] ?? [],
        $pending[$locationId] ?? null,
        $latest[$locationId] ?? null
    );
}

function pinFetchList(PDO $pdo, int $managerId): array
{
    $stmt = $pdo->prepare("
        SELECT
            l.*,
            u.user_username AS created_by_username,
            a.assignment_id,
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
        LEFT JOIN location_manager_assignments a
            ON a.location_id = l.location_id
           AND a.manager_id = :assigned_manager_id
           AND a.assignment_status = 'approved'
        WHERE l.created_by = :created_manager_id
           OR a.assignment_id IS NOT NULL
        ORDER BY FIELD(l.location_status, 'pending', 'active', 'flagged', 'archived'),
                 l.updated_at DESC,
                 l.location_id DESC
    ");

    $stmt->execute([
        'assigned_manager_id' => $managerId,
        'created_manager_id'  => $managerId,
    ]);

    $rows = $stmt->fetchAll();
    $locationIds = array_map(
        static fn (array $row): int => (int) $row['location_id'],
        $rows
    );

    $roomsByLocation = pinFetchRooms($pdo, $locationIds);
    $pendingByLocation = pinFetchPendingRequests($pdo, $locationIds);
    $latestByLocation = pinFetchLatestChanges($pdo, $locationIds);

    return array_map(
        static fn (array $row): array => pinShape(
            $row,
            $roomsByLocation[(int) $row['location_id']] ?? [],
            $pendingByLocation[(int) $row['location_id']] ?? null,
            $latestByLocation[(int) $row['location_id']] ?? null
        ),
        $rows
    );
}

switch ($method) {
    case 'GET':
        jsonResponse([
            'ok'    => true,
            'pins'  => pinFetchList($pdo, $managerId),
        ]);

    case 'POST':
        requireApiCsrf();

        $input = apiInput();
        $data = pinValidateInput($pdo, $input, pinRoomTypes());

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare("
                INSERT INTO locations (
                    location_name,
                    location_slug,
                    location_description,
                    location_address,
                    location_category,
                    latitude,
                    longitude,
                    location_status,
                    created_by
                ) VALUES (
                    :location_name,
                    :location_slug,
                    :location_description,
                    :location_address,
                    :location_category,
                    :latitude,
                    :longitude,
                    'pending',
                    :created_by
                )
            ");

            $stmt->execute([
                'location_name'        => $data['location_name'],
                'location_slug'        => $data['location_slug'],
                'location_description' => $data['location_description'],
                'location_address'     => $data['location_address'],
                'location_category'    => $data['location_category'],
                'latitude'             => $data['latitude'],
                'longitude'            => $data['longitude'],
                'created_by'           => $managerId,
            ]);

            $locationId = (int) $pdo->lastInsertId();

            $roomStmt = $pdo->prepare("
                INSERT INTO comfort_rooms (location_id, room_type, room_label, room_floor, room_status)
                VALUES (:location_id, :room_type, :room_label, :room_floor, 'active')
            ");

            foreach ($data['rooms'] as $room) {
                $roomStmt->execute([
                    'location_id' => $locationId,
                    'room_type'   => $room['room_type'],
                    'room_label'  => $room['room_label'],
                    'room_floor'  => $room['room_floor'],
                ]);
            }

            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $error;
        }

        logActivity($pdo, $managerId, $_SESSION['user_email'] ?? null, 'create_comfort_room_pin', 'success');

        jsonResponse([
            'ok'  => true,
            'pin' => pinFetchOne($pdo, $managerId, $locationId),
        ], 201);

    case 'PATCH':
    case 'PUT':
        requireApiCsrf();

        $input = apiInput();
        $locationId = filter_var(
            $_GET['location_id'] ?? $input['location_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($locationId === false) {
            jsonError('Choose a valid pin.');
        }

        $existing = pinFindManageable($pdo, $managerId, $locationId);

        if (!$existing) {
            jsonError('That pin does not exist or is not yours to edit.', 404);
        }

        $data = pinValidateInput($pdo, $input, pinRoomTypes(), $locationId);

        $roomStmt = $pdo->prepare("
            SELECT comfort_room_id
            FROM comfort_rooms
            WHERE location_id = :location_id
        ");
        $roomStmt->execute(['location_id' => $locationId]);
        $existingRoomIds = array_map(
            static fn (array $room): int => (int) $room['comfort_room_id'],
            $roomStmt->fetchAll()
        );

        foreach ($data['rooms'] as $room) {
            if ($room['comfort_room_id'] !== null && !in_array($room['comfort_room_id'], $existingRoomIds, true)) {
                jsonError('One of the comfort rooms does not belong to this pin.');
            }
        }

        // Published pins are not changed until an administrator approves.
        if ($existing['location_status'] === 'active') {
            pinUpsertChangeRequest($pdo, $locationId, $managerId, 'update', $data);

            logActivity(
                $pdo,
                $managerId,
                $_SESSION['user_email'] ?? null,
                'request_comfort_room_pin_update',
                'success'
            );

            jsonResponse([
                'ok'      => true,
                'pending' => true,
                'pin'     => pinFetchOne($pdo, $managerId, $locationId),
            ]);
        }

        $nextStatus = in_array($existing['location_status'], ['archived', 'flagged'], true)
            ? 'pending'
            : $existing['location_status'];

        $pdo->beginTransaction();

        try {
            pinApplyUpdate($pdo, $locationId, $data);

            if ($nextStatus !== $existing['location_status']) {
                $stmt = $pdo->prepare("
                    UPDATE locations
                    SET location_status = :location_status
                    WHERE location_id = :location_id
                ");
                $stmt->execute([
                    'location_status' => $nextStatus,
                    'location_id'     => $locationId,
                ]);
            }

            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $error;
        }

        logActivity($pdo, $managerId, $_SESSION['user_email'] ?? null, 'update_comfort_room_pin', 'success');

        jsonResponse([
            'ok'      => true,
            'pending' => false,
            'pin'     => pinFetchOne($pdo, $managerId, $locationId),
        ]);

    case 'DELETE':
        requireApiCsrf();

        $input = apiInput();
        $locationId = filter_var(
            $_GET['location_id'] ?? $input['location_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($locationId === false) {
            jsonError('Choose a valid pin.');
        }

        $existing = pinFindManageable($pdo, $managerId, $locationId);

        if (!$existing) {
            jsonError('That pin does not exist or is not yours to delete.', 404);
        }

        if (($_GET['cancel_request'] ?? '') === '1') {
            $stmt = $pdo->prepare("
                DELETE FROM location_change_requests
                WHERE location_id = :location_id
                  AND request_status = 'pending'
            ");
            $stmt->execute(['location_id' => $locationId]);

            logActivity(
                $pdo,
                $managerId,
                $_SESSION['user_email'] ?? null,
                'cancel_comfort_room_pin_request',
                'success'
            );

            jsonResponse([
                'ok'          => true,
                'cancelled'   => true,
                'location_id' => $locationId,
                'pin'         => pinFetchOne($pdo, $managerId, $locationId),
            ]);
        }

        // Published pins are not deleted until an administrator approves.
        if ($existing['location_status'] === 'active') {
            pinUpsertChangeRequest($pdo, $locationId, $managerId, 'delete', null);

            logActivity(
                $pdo,
                $managerId,
                $_SESSION['user_email'] ?? null,
                'request_comfort_room_pin_delete',
                'success'
            );

            jsonResponse([
                'ok'      => true,
                'pending' => true,
                'pin'     => pinFetchOne($pdo, $managerId, $locationId),
            ]);
        }

        $stmt = $pdo->prepare('DELETE FROM locations WHERE location_id = :location_id');
        $stmt->execute(['location_id' => $locationId]);

        logActivity($pdo, $managerId, $_SESSION['user_email'] ?? null, 'delete_comfort_room_pin', 'success');

        jsonResponse([
            'ok'          => true,
            'deleted'     => true,
            'location_id' => $locationId,
        ]);

    default:
        header('Allow: GET, POST, PATCH, PUT, DELETE');
        jsonError('Method not allowed.', 405);
}
