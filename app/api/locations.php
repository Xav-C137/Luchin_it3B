<?php
require_once __DIR__ . '/_bootstrap.php';

requireApiMethod('GET');

// Public, read-only endpoint: guests can browse locations, scores, and visible
// review notes. Writing ratings is protected separately in ratings.php.

/**
 * Read a float from the query string, falling back to a default.
 */


if ($_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(405); header('Allow: GET'); exit; }

$queryFloat = static function (string $key, float $default): float {
    if (!isset($_GET[$key]) || $_GET[$key] === '') {
        return $default;
    }

    $value = filter_var($_GET[$key], FILTER_VALIDATE_FLOAT);

    return $value === false ? $default : (float) $value;
};

$south = max(-90.0, min(90.0, $queryFloat('south', 8.31)));
$north = max(-90.0, min(90.0, $queryFloat('north', 8.41)));
$west  = max(-180.0, min(180.0, $queryFloat('west', 124.82)));
$east  = max(-180.0, min(180.0, $queryFloat('east', 124.92)));

if ($south > $north || $west > $east) {
    jsonError('Invalid map bounds.');
}

$limit = 500;

$sql = "
    SELECT
        l.location_id,
        l.location_name,
        l.location_slug,
        l.location_description,
        l.location_address,
        l.location_category,
        l.latitude,
        l.longitude,
        cr.comfort_room_id,
        cr.room_type,
        cr.room_label,
        cr.room_floor,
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
        ) AS latest_note
    FROM (
        SELECT location_id
        FROM locations
        WHERE location_status = 'active'
          AND latitude BETWEEN :south AND :north
          AND longitude BETWEEN :west AND :east
        ORDER BY location_id
        LIMIT {$limit}
    ) bounds
    JOIN locations l ON l.location_id = bounds.location_id
    LEFT JOIN comfort_rooms cr
        ON cr.location_id = l.location_id
       AND cr.room_status = 'active'
    ORDER BY
        l.location_id,
        FIELD(cr.room_type, 'mens', 'womens', 'all_gender', 'family'),
        cr.room_label
";

$stmt = $pdo->prepare($sql);
$stmt->execute([
    'south' => $south,
    'north' => $north,
    'west'  => $west,
    'east'  => $east,
]);

$locations = [];

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $locationId = (int) $row['location_id'];

    if (!isset($locations[$locationId])) {
        $locations[$locationId] = [
            'location_id'          => $locationId,
            'location_name'        => $row['location_name'],
            'location_slug'        => $row['location_slug'],
            'location_description' => $row['location_description'],
            'location_address'     => $row['location_address'],
            'location_category'    => $row['location_category'],
            'latitude'             => (float) $row['latitude'],
            'longitude'            => (float) $row['longitude'],
            'overall_score'        => null,
            'rating_count'         => 0,
            'worst_room'           => null,
            'last_rated_at'        => null,
            'rooms'                => [],
        ];
    }

    if ($row['comfort_room_id'] !== null) {
        $locations[$locationId]['rooms'][] = [
            'comfort_room_id' => (int) $row['comfort_room_id'],
            'room_type'       => $row['room_type'],
            'room_label'      => $row['room_label'],
            'room_floor'      => $row['room_floor'],
            'avg_ew_score'    => $row['avg_ew_score'] !== null ? (float) $row['avg_ew_score'] : null,
            'rating_count'    => (int) $row['rating_count'],
            'last_rated_at'   => $row['last_rated_at'],
            'latest_note'     => $row['latest_note'],
        ];
    }
}

foreach ($locations as &$location) {
    $weightedTotal = 0.0;
    $ratingCount = 0;
    $worstRoom = null;
    $lastRatedAt = null;

    foreach ($location['rooms'] as $room) {
        $count = (int) $room['rating_count'];

        if ($count > 0 && $room['avg_ew_score'] !== null) {
            $weightedTotal += $room['avg_ew_score'] * $count;
            $ratingCount += $count;

            if ($worstRoom === null || $room['avg_ew_score'] > $worstRoom['avg_ew_score']) {
                $worstRoom = [
                    'comfort_room_id' => $room['comfort_room_id'],
                    'room_type'       => $room['room_type'],
                    'avg_ew_score'    => $room['avg_ew_score'],
                ];
            }
        }

        if (
            $room['last_rated_at'] !== null
            && ($lastRatedAt === null || $room['last_rated_at'] > $lastRatedAt)
        ) {
            $lastRatedAt = $room['last_rated_at'];
        }
    }

    $location['overall_score'] = $ratingCount > 0
        ? round($weightedTotal / $ratingCount, 2)
        : null;
    $location['rating_count'] = $ratingCount;
    $location['worst_room'] = $worstRoom;
    $location['last_rated_at'] = $lastRatedAt;
}

unset($location);

$locations = array_values($locations);

jsonResponse([
    'ok' => true,
    'locations' => $locations,
    'meta' => [
        'count' => count($locations),
        'limit' => $limit,
        'bounds' => [
            'south' => $south,
            'north' => $north,
            'west'  => $west,
            'east'  => $east,
        ],
    ],
]);
