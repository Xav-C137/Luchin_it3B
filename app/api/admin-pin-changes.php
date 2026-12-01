<?php
/**
 * Admin review of manager changes to published pins.
 *
 * Managers stage updates and deletions in `location_change_requests`.
 * Administrators approve or reject those requests here.
 */

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../functions/pins.php';

requireApiLogin();
requireApiRole(['admin']);

$adminId = (int) $_SESSION['user_id'];
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

function changeReasonText(string $prefix, string $reason): ?string
{
    $text = trim($prefix . ' ' . $reason);

    if ($text === '') {
        return null;
    }

    if (function_exists('mb_strlen') && mb_strlen($text) > 500) {
        return mb_substr($text, 0, 500);
    }

    return strlen($text) > 500 ? substr($text, 0, 500) : $text;
}

function changeFetchPending(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            r.request_id,
            r.location_id,
            r.manager_id,
            r.request_type,
            r.request_payload,
            r.request_status,
            r.created_at,
            l.location_name,
            l.location_address,
            l.latitude,
            l.longitude,
            l.location_status,
            u.user_username AS manager_username
        FROM location_change_requests r
        JOIN locations l ON l.location_id = r.location_id
        JOIN users u ON u.user_id = r.manager_id
        WHERE r.request_status = 'pending'
        ORDER BY r.created_at ASC, r.request_id ASC
    ");

    $requests = [];

    foreach ($stmt->fetchAll() as $row) {
        $payload = null;

        if ($row['request_payload'] !== null && $row['request_payload'] !== '') {
            $decoded = json_decode((string) $row['request_payload'], true);

            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $requests[] = [
            'request_id'     => (int) $row['request_id'],
            'location_id'    => (int) $row['location_id'],
            'manager_username' => $row['manager_username'],
            'request_type'   => $row['request_type'],
            'request_status' => $row['request_status'],
            'payload'        => $payload,
            'created_at'     => $row['created_at'],
            'current'        => [
                'location_name'   => $row['location_name'],
                'location_address' => $row['location_address'],
                'latitude'        => (float) $row['latitude'],
                'longitude'       => (float) $row['longitude'],
                'location_status' => $row['location_status'],
            ],
        ];
    }

    return $requests;
}

switch ($method) {
    case 'GET':
        $requests = changeFetchPending($pdo);

        jsonResponse([
            'ok'       => true,
            'requests' => $requests,
            'count'    => count($requests),
        ]);

    case 'POST':
        requireApiCsrf();

        $input = apiInput();

        $requestId = filter_var(
            $input['request_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($requestId === false) {
            jsonError('Choose a valid change request.');
        }

        $action = (string) ($input['action'] ?? '');
        $reason = trim((string) ($input['reason'] ?? ''));

        if (!in_array($action, ['approve', 'reject'], true)) {
            jsonError('Choose whether to approve or deny this change.');
        }

        if (function_exists('mb_strlen') ? mb_strlen($reason) > 500 : strlen($reason) > 500) {
            jsonError('The reason must be 500 characters or fewer.');
        }

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare("
                SELECT
                    r.*,
                    l.location_name,
                    l.location_status
                FROM location_change_requests r
                JOIN locations l ON l.location_id = r.location_id
                WHERE r.request_id = :request_id
                FOR UPDATE
            ");
            $stmt->execute(['request_id' => $requestId]);
            $request = $stmt->fetch();

            if (!$request) {
                $pdo->rollBack();
                jsonError('That change request no longer exists.', 404);
            }

            if ($request['request_status'] !== 'pending') {
                $pdo->rollBack();
                jsonError('That change request was already reviewed.', 409);
            }

            if ($request['location_status'] !== 'active') {
                $pdo->rollBack();
                jsonError('This pin is not published, so the change cannot be applied.', 409);
            }

            $locationId = (int) $request['location_id'];
            $requestType = $request['request_type'];
            $deleted = false;

            if ($action === 'approve') {
                if ($requestType === 'update') {
                    $payload = $request['request_payload'] !== null
                        ? json_decode((string) $request['request_payload'], true)
                        : null;

                    if (!is_array($payload)) {
                        $pdo->rollBack();
                        jsonError('The proposed changes are missing or invalid.', 422);
                    }

                    $data = pinValidateInput($pdo, $payload, pinRoomTypes(), $locationId);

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
                        if (
                            $room['comfort_room_id'] !== null
                            && !in_array($room['comfort_room_id'], $existingRoomIds, true)
                        ) {
                            $pdo->rollBack();
                            jsonError('One of the comfort rooms does not belong to this pin.', 422);
                        }
                    }

                    pinApplyUpdate($pdo, $locationId, $data);

                    $stmt = $pdo->prepare("
                        UPDATE location_change_requests SET
                            request_status = 'approved',
                            reviewed_by = :reviewed_by,
                            reviewed_at = NOW(),
                            review_note = :review_note
                        WHERE request_id = :request_id
                    ");
                    $stmt->execute([
                        'reviewed_by' => $adminId,
                        'review_note' => $reason !== '' ? $reason : null,
                        'request_id'  => $requestId,
                    ]);

                    $stmt = $pdo->prepare("
                        INSERT INTO moderation_actions (
                            admin_id,
                            location_id,
                            action_type,
                            action_reason
                        ) VALUES (
                            :admin_id,
                            :location_id,
                            'approve_location',
                            :action_reason
                        )
                    ");
                    $stmt->execute([
                        'admin_id'      => $adminId,
                        'location_id'   => $locationId,
                        'action_reason' => changeReasonText('Approved pin update.', $reason),
                    ]);

                    logActivity(
                        $pdo,
                        $adminId,
                        $_SESSION['user_email'] ?? null,
                        'approve_pin_update',
                        'success'
                    );
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO moderation_actions (
                            admin_id,
                            location_id,
                            action_type,
                            action_reason
                        ) VALUES (
                            :admin_id,
                            :location_id,
                            'archive_location',
                            :action_reason
                        )
                    ");
                    $stmt->execute([
                        'admin_id'      => $adminId,
                        'location_id'   => $locationId,
                        'action_reason' => changeReasonText('Approved pin deletion.', $reason),
                    ]);

                    $stmt = $pdo->prepare('DELETE FROM locations WHERE location_id = :location_id');
                    $stmt->execute(['location_id' => $locationId]);

                    logActivity(
                        $pdo,
                        $adminId,
                        $_SESSION['user_email'] ?? null,
                        'approve_pin_delete',
                        'success'
                    );

                    $deleted = true;
                }
            } else {
                $stmt = $pdo->prepare("
                    UPDATE location_change_requests SET
                        request_status = 'rejected',
                        reviewed_by = :reviewed_by,
                        reviewed_at = NOW(),
                        review_note = :review_note
                    WHERE request_id = :request_id
                ");
                $stmt->execute([
                    'reviewed_by' => $adminId,
                    'review_note' => $reason !== '' ? $reason : null,
                    'request_id'  => $requestId,
                ]);

                $stmt = $pdo->prepare("
                    INSERT INTO moderation_actions (
                        admin_id,
                        location_id,
                        action_type,
                        action_reason
                    ) VALUES (
                        :admin_id,
                        :location_id,
                        'reject_location',
                        :action_reason
                    )
                ");
                $stmt->execute([
                    'admin_id'      => $adminId,
                    'location_id'   => $locationId,
                    'action_reason' => changeReasonText(
                        $requestType === 'update' ? 'Denied pin update.' : 'Denied pin deletion.',
                        $reason
                    ),
                ]);

                logActivity(
                    $pdo,
                    $adminId,
                    $_SESSION['user_email'] ?? null,
                    'reject_pin_change',
                    'success'
                );
            }

            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $error;
        }

        jsonResponse([
            'ok'         => true,
            'request_id' => $requestId,
            'action'     => $action,
            'deleted'    => $deleted,
        ]);

    default:
        header('Allow: GET, POST');
        jsonError('Method not allowed.', 405);
}
