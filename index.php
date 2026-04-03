<?php
require_once __DIR__ . '/includes/system_auth.php';
if (isLoggedIn()) {
    $role = userRole();
    header("Location: {$role}/{$role}_dashboard.php");
} else {
    header('Location: login.php');
}
exit;
?>
