<?php

function loginUser($pdo,$login,$password) {
    #Query 2
    $sql = "
        SELECT
            user_id,
            user_email,
            user_username,
            user_password,
            user_role,
            user_status,
            user_suspended_until
        FROM users
        WHERE user_email = :login
            OR user_username = :login
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['login' => $login]);

    $user = $stmt->fetch();

    if(!$user) {
        return false;
    }

    if(!password_verify($password, $user['user_password'])) {
        return false;
    }

    if (isSuspendedUntil(
        $user['user_status'] ?? 'active',
        $user['user_suspended_until'] ?? null
    )) {
        return 'suspended';
    }

    // Check if user already has an active session
    if(hasActiveUserSession($pdo,$user['user_id'])) {
        return 'active_session';
        
    }

    $_SESSION['user_id'] = $user['user_id'];
    $_SESSION['user_email'] = $user['user_email'];
    $_SESSION['user_username'] = $user['user_username'];
    $_SESSION['user_role'] = $user['user_role'];
    
    $_SESSION['session_id'] = startUserSession($pdo);
    
    return true;
}

function requireLogin() {
    if(!isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/index.php');
        exit;
    }

    checkSessionTimeout();
}

function requireRole($role) {
    requireLogin();

    $allowedRoles = is_array($role) ? $role : [$role];

    if (!in_array($_SESSION['user_role'] ?? null, $allowedRoles, true)) {
        http_response_code(403);
        die('Access Denied.');
    }
}

function isSuspendedUntil(?string $status, ?string $suspendedUntil): bool {
    if (($status ?? 'active') !== 'suspended') {
        return false;
    }

    if ($suspendedUntil === null || $suspendedUntil === '') {
        return true;
    }

    $expiresAt = strtotime($suspendedUntil);

    return $expiresAt !== false && $expiresAt > time();
}

function isUserSuspended($pdo, int $userId): bool {
    $stmt = $pdo->prepare("
        SELECT user_status, user_suspended_until
        FROM users
        WHERE user_id = :user_id
        LIMIT 1
    ");

    $stmt->execute(['user_id' => $userId]);
    $user = $stmt->fetch();

    if (!$user) {
        return false;
    }

    return isSuspendedUntil(
        $user['user_status'] ?? 'active',
        $user['user_suspended_until'] ?? null
    );
}

?>