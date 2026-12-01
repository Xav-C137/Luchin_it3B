<?php
require_once __DIR__ . '/_bootstrap.php';

requireApiMethod('POST');
requireApiLogin();
requireApiCsrf();

$input = apiInput();

$roomId = filter_var(
    $input['comfort_room_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($roomId === false) {
    jsonError('Choose a valid comfort room.');
}

$ewScore = filter_var(
    $input['ew_score'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 10]]
);

if ($ewScore === false) {
    jsonError('The ew score must be a whole number from 1 to 10.');
}

$odorLevel = null;

if (isset($input['odor_level']) && $input['odor_level'] !== '' && $input['odor_level'] !== null) {
    $odorLevel = filter_var(
        $input['odor_level'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 5]]
    );

    if ($odorLevel === false) {
        jsonError('The odor level must be between 1 and 5.');
    }
}

$cleanlinessLevel = null;

if (
    isset($input['cleanliness_level'])
    && $input['cleanliness_level'] !== ''
    && $input['cleanliness_level'] !== null
) {
    $cleanlinessLevel = filter_var(
        $input['cleanliness_level'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 5]]
    );

    if ($cleanlinessLevel === false) {
        jsonError('The cleanliness level must be between 1 and 5.');
    }
}

$noteInput = $input['rating_note'] ?? null;

if ($noteInput !== null && !is_string($noteInput)) {
    jsonError('The note must be text.');
}

$note = $noteInput !== null ? trim($noteInput) : '';
$noteLength = function_exists('mb_strlen') ? mb_strlen($note) : strlen($note);

if ($noteLength > 560) {
    jsonError('Keep the note to 560 characters or fewer.');
}

if ($note === '') {
    $note = null;
}

if (isUserSuspended($pdo, (int) $_SESSION['user_id'])) {
    jsonError('Your account is suspended, so ratings cannot be submitted.', 403);
}

$stmt = $pdo->prepare("
    SELECT
        cr.comfort_room_id,
        cr.room_type,
        cr.room_status,
        l.location_status
    FROM comfort_rooms cr
    JOIN locations l ON l.location_id = cr.location_id
    WHERE cr.comfort_room_id = :room_id
    LIMIT 1
");

$stmt->execute(['room_id' => $roomId]);
$room = $stmt->fetch();

if (!$room) {
    jsonError('That comfort room does not exist.', 404);
}

if ($room['room_status'] !== 'active' || $room['location_status'] !== 'active') {
    jsonError('That comfort room is not accepting ratings right now.', 409);
}

$stmt = $pdo->prepare("
    INSERT INTO ew_ratings (
        comfort_room_id,
        user_id,
        ew_score,
        has_soap,
        has_tissue,
        odor_level,
        cleanliness_level,
        rating_note
    ) VALUES (
        :comfort_room_id,
        :user_id,
        :ew_score,
        :has_soap,
        :has_tissue,
        :odor_level,
        :cleanliness_level,
        :rating_note
    )
");

$stmt->execute([
    'comfort_room_id'  => $roomId,
    'user_id'          => (int) $_SESSION['user_id'],
    'ew_score'         => $ewScore,
    'has_soap'         => apiBool($input['has_soap'] ?? false),
    'has_tissue'       => apiBool($input['has_tissue'] ?? false),
    'odor_level'       => $odorLevel,
    'cleanliness_level' => $cleanlinessLevel,
    'rating_note'      => $note,
]);

$ratingId = (int) $pdo->lastInsertId();

logActivity(
    $pdo,
    (int) $_SESSION['user_id'],
    $_SESSION['user_email'] ?? null,
    'submit_ew_rating',
    'success'
);

$stmt = $pdo->prepare("
    SELECT
        cr.avg_ew_score,
        cr.rating_count,
        cr.last_rated_at,
        (
            SELECT r.rating_note
            FROM ew_ratings r
            WHERE r.comfort_room_id = cr.comfort_room_id
              AND r.is_visible = 1
              AND r.rating_note IS NOT NULL
            ORDER BY r.rated_at DESC
            LIMIT 1
        ) AS latest_note,
        (
            SELECT r.rated_at
            FROM ew_ratings r
            WHERE r.rating_id = :rating_id
            LIMIT 1
        ) AS rated_at
    FROM comfort_rooms cr
    WHERE cr.comfort_room_id = :room_id
");

$stmt->execute([
    'rating_id' => $ratingId,
    'room_id'   => $roomId,
]);

$updated = $stmt->fetch();

if (!$updated) {
    jsonError('The rating was saved, but updated stats could not be loaded.', 500);
}

jsonResponse([
    'ok' => true,
    'message' => 'Rating submitted.',
    'room' => [
        'comfort_room_id' => $roomId,
        'avg_ew_score'    => $updated['avg_ew_score'] !== null ? (float) $updated['avg_ew_score'] : null,
        'rating_count'    => (int) $updated['rating_count'],
        'last_rated_at'   => $updated['last_rated_at'],
        'latest_note'     => $updated['latest_note'],
    ],
    'rating' => [
        'rating_id' => $ratingId,
        'ew_score'  => (int) $ewScore,
        'rated_at'  => $updated['rated_at'],
    ],
], 201);
