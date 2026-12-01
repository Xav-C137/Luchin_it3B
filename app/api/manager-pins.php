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

requireApiLogin();
requireApiRole(['manager']);

$managerId = (int) $_SESSION['user_id'];
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$categories = ['mall', 'park', 'transport', 'school', 'government', 'office', 'other'];
$roomTypes = ['mens', 'womens', 'all_gender', 'family'];

function pinTextLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
}

function pinSlugBase(string $value): string
{
    $slug = strtolower(trim($value));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');

    return $slug !== '' ? substr($slug, 0, 125) : 'comfort-room';
}

function pinUniqueSlug(PDO $pdo, string $name, ?int $ignoreLocationId = null): string
{
    $base = pinSlugBase($name);
    $slug = $base;
    $suffix = 2;

    $stmt = $pdo->prepare('SELECT location_id FROM locations WHERE location_slug = :slug LIMIT 1');

    while (true) {
        $stmt->execute(['slug' => $slug]);
        $existing = $stmt->fetch();

        if (
            !$existing
            || ($ignoreLocationId !== null && (int) $existing['location_id'] === $ignoreLocationId)
        ) {
            return $slug;
        }

        $slug = substr($base, 0, 130) . '-' . $suffix;
        $suffix++;
    }
}

/**
 * Validate a create/update payload and normalise it for the database.
 * Calls jsonError() (which exits) when anything is invalid.
 */
function pinValidateInput(PDO $pdo, array $input, array $categories, array $roomTypes, ?int $ignoreLocationId = null): array
{
    $name = trim((string) ($input['location_name'] ?? ''));
    $address = trim((string) ($input['location_address'] ?? ''));
    $description = trim((string) ($input['location_description'] ?? ''));
    $category = (string) ($input['location_category'] ?? 'other');

    if ($name === '') {
        jsonError('Give the pin a name.');
    }

    if (pinTextLength($name) > 120) {
        jsonError('The pin name must be 120 characters or fewer.');
    }

    if ($address === '') {
        jsonError('Add an address or campus location.');
    }

    if (pinTextLength($address) > 255) {
        jsonError('The address must be 255 characters or fewer.');
    }

    if (pinTextLength($description) > 500) {
        jsonError('The description must be 500 characters or fewer.');
    }

    if (!in_array($category, $categories, true)) {
        jsonError('Choose a valid category.');
    }

    $latitude = filter_var($input['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $longitude = filter_var($input['longitude'] ?? null, FILTER_VALIDATE_FLOAT);

    if ($latitude === false || $latitude < -90 || $latitude > 90) {
        jsonError('The latitude must be a number between -90 and 90.');
    }

    if ($longitude === false || $longitude < -180 || $longitude > 180) {
        jsonError('The longitude must be a number between -180 and 180.');
    }

    $roomsInput = $input['rooms'] ?? null;

    if (!is_array($roomsInput) || count($roomsInput) === 0) {
        jsonError('Add at least one comfort room to this pin.');
    }

    if (count($roomsInput) > 20) {
        jsonError('A pin can have at most 20 comfort rooms.');
    }

    $rooms = [];
    $seen = [];

    foreach ($roomsInput as $roomInput) {
        if (!is_array($roomInput)) {
            jsonError('One of the comfort rooms is invalid.');
        }

        $roomType = (string) ($roomInput['room_type'] ?? '');
        $label = trim((string) ($roomInput['room_label'] ?? ''));
        $floor = trim((string) ($roomInput['room_floor'] ?? ''));

        if (!in_array($roomType, $roomTypes, true)) {
            jsonError('Choose a valid room type for every comfort room.');
        }

        if ($label === '') {
            jsonError('Every comfort room needs a label, such as a building or wing.');
        }

        if (pinTextLength($label) > 60) {
            jsonError('A room label must be 60 characters or fewer.');
        }

        if (pinTextLength($floor) > 30) {
            jsonError('A floor description must be 30 characters or fewer.');
        }

        $key = $roomType . '|' . strtolower($label);

        if (isset($seen[$key])) {
            jsonError('Two comfort rooms cannot have the same type and label.');
        }

        $seen[$key] = true;

        $roomId = null;

        if (isset($roomInput['comfort_room_id']) && $roomInput['comfort_room_id'] !== '') {
            $roomId = filter_var(
                $roomInput['comfort_room_id'],
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($roomId === false) {
                jsonError('One of the comfort room IDs is invalid.');
            }
        }

        $rooms[] = [
            'comfort_room_id' => $roomId,
            'room_type'       => $roomType,
            'room_label'      => $label,
            'room_floor'      => $floor !== '' ? $floor : null,
        ];
    }

    return [
        'location_name'        => $name,
        'location_slug'        => pinUniqueSlug($pdo, $name, $ignoreLocationId),
        'location_description' => $description !== '' ? $description : null,
        'location_address'     => $address,
        'location_category'    => $category,
        'latitude'             => (float) $latitude,
        'longitude'            => (float) $longitude,
        'rooms'                => $rooms,
    ];
}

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

function pinShape(array $row, array $rooms): array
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

function pinFetchOne(PDO $pdo, int $managerId, int $locationId): ?array
{
    $row = pinFindManageable($pdo, $managerId, $locationId);

    if (!$row) {
        return null;
    }

    $rooms = pinFetchRooms($pdo, [$locationId]);

    return pinShape($row, $rooms[$locationId] ?? []);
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
    $roomsByLocation = pinFetchRooms($pdo, array_map(
        static fn (array $row): int => (int) $row['location_id'],
        $rows
    ));

    return array_map(
        static fn (array $row): array => pinShape($row, $roomsByLocation[(int) $row['location_id']] ?? []),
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
        $data = pinValidateInput($pdo, $input, $categories, $roomTypes);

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

        $data = pinValidateInput($pdo, $input, $categories, $roomTypes, $locationId);

        $nextStatus = in_array($existing['location_status'], ['archived', 'flagged'], true)
            ? 'pending'
            : $existing['location_status'];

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

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare("
                UPDATE locations SET
                    location_name = :location_name,
                    location_slug = :location_slug,
                    location_description = :location_description,
                    location_address = :location_address,
                    location_category = :location_category,
                    latitude = :latitude,
                    longitude = :longitude,
                    location_status = :location_status
                WHERE location_id = :location_id
            ");

            $stmt->execute([
                'location_name'        => $data['location_name'],
                'location_slug'        => $data['location_slug'],
                'location_description' => $data['location_description'],
                'location_address'     => $data['location_address'],
                'location_category'    => $data['location_category'],
                'latitude'             => $data['latitude'],
                'longitude'            => $data['longitude'],
                'location_status'      => $nextStatus,
                'location_id'          => $locationId,
            ]);

            $keepRoomIds = [];

            $updateStmt = $pdo->prepare("
                UPDATE comfort_rooms SET
                    room_type = :room_type,
                    room_label = :room_label,
                    room_floor = :room_floor
                WHERE comfort_room_id = :comfort_room_id
                  AND location_id = :location_id
            ");

            $insertStmt = $pdo->prepare("
                INSERT INTO comfort_rooms (location_id, room_type, room_label, room_floor, room_status)
                VALUES (:location_id, :room_type, :room_label, :room_floor, 'active')
            ");

            foreach ($data['rooms'] as $room) {
                $roomId = $room['comfort_room_id'];

                if ($roomId !== null) {
                    $updateStmt->execute([
                        'room_type'   => $room['room_type'],
                        'room_label'  => $room['room_label'],
                        'room_floor'  => $room['room_floor'],
                        'comfort_room_id' => $roomId,
                        'location_id' => $locationId,
                    ]);

                    $keepRoomIds[] = $roomId;
                } else {
                    $insertStmt->execute([
                        'location_id' => $locationId,
                        'room_type'   => $room['room_type'],
                        'room_label'  => $room['room_label'],
                        'room_floor'  => $room['room_floor'],
                    ]);

                    $keepRoomIds[] = (int) $pdo->lastInsertId();
                }
            }

            $removeRoomIds = array_values(array_diff($existingRoomIds, $keepRoomIds));

            if ($removeRoomIds !== []) {
                $placeholders = implode(',', array_fill(0, count($removeRoomIds), '?'));
                $deleteStmt = $pdo->prepare("
                    DELETE FROM comfort_rooms
                    WHERE location_id = ?
                      AND comfort_room_id IN ({$placeholders})
                ");
                $deleteStmt->execute(array_merge([$locationId], $removeRoomIds));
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
            'ok'  => true,
            'pin' => pinFetchOne($pdo, $managerId, $locationId),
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

        $stmt = $pdo->prepare('DELETE FROM locations WHERE location_id = :location_id');
        $stmt->execute(['location_id' => $locationId]);

        logActivity($pdo, $managerId, $_SESSION['user_email'] ?? null, 'delete_comfort_room_pin', 'success');

        jsonResponse([
            'ok'         => true,
            'location_id' => $locationId,
        ]);

    default:
        header('Allow: GET, POST, PATCH, PUT, DELETE');
        jsonError('Method not allowed.', 405);
}
