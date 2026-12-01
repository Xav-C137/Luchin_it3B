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


?>

<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
    </head>
    <body>
        <h1>Welcome, Manager</h1>
        <a href="../../auth/signout.php">Sign Out</a>
    </body>
</html>