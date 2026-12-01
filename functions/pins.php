<?php
/**
 * Shared helpers for comfort-room pins.
 *
 * Managers stage edits/deletes for published pins; administrators apply the
 * approved payloads. Both endpoints use the validation and apply helpers here.
 */

function pinRoomTypes(): array
{
    return ['mens', 'womens', 'all_gender', 'family'];
}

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
function pinValidateInput(PDO $pdo, array $input, array $roomTypes, ?int $ignoreLocationId = null): array
{
    $name = trim((string) ($input['location_name'] ?? ''));
    $description = trim((string) ($input['location_description'] ?? ''));

    if ($name === '') {
        jsonError('Give the pin a name.');
    }

    if (pinTextLength($name) > 120) {
        jsonError('The pin name must be 120 characters or fewer.');
    }

    if (pinTextLength($description) > 500) {
        jsonError('The description must be 500 characters or fewer.');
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
        'location_address'     => $rooms[0]['room_label'],
        'location_category'    => 'school',
        'latitude'             => (float) $latitude,
        'longitude'            => (float) $longitude,
        'rooms'                => $rooms,
    ];
}

/**
 * Apply validated location fields and room changes to a live pin.
 * The caller is responsible for the surrounding transaction.
 */
function pinApplyUpdate(PDO $pdo, int $locationId, array $data): void
{
    $stmt = $pdo->prepare("
        UPDATE locations SET
            location_name = :location_name,
            location_slug = :location_slug,
            location_description = :location_description,
            location_address = :location_address,
            location_category = :location_category,
            latitude = :latitude,
            longitude = :longitude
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
        'location_id'          => $locationId,
    ]);

    pinApplyRooms($pdo, $locationId, $data['rooms']);
}

/**
 * Reconcile a pin's comfort rooms against a validated room list.
 * Existing rooms are updated, new rooms are inserted, and removed rooms are
 * deleted (which also removes their ratings).
 */
function pinApplyRooms(PDO $pdo, int $locationId, array $rooms): void
{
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

    foreach ($rooms as $room) {
        $roomId = $room['comfort_room_id'];

        if ($roomId !== null && in_array($roomId, $existingRoomIds, true)) {
            $updateStmt->execute([
                'room_type'       => $room['room_type'],
                'room_label'      => $room['room_label'],
                'room_floor'      => $room['room_floor'],
                'comfort_room_id' => $roomId,
                'location_id'     => $locationId,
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
}
