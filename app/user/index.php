<?php

require '../../config/config.php';
requireRole('user');

logActivity(   
    $pdo,
    $_SESSION['user_id'],
    $_SESSION['user_email'],
    'view_user_dashboard',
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
        <h1>Welcome, User</h1>
        <a href="../../auth/signout.php">Sign Out</a>
    </body>
</html>