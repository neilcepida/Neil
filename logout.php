<?php
require_once __DIR__ . '/includes/system_auth.php';
require_once __DIR__ . '/db.php';
if (isLoggedIn()) logAction($pdo, "Logged out");
session_destroy();
header('Location: login.php');
exit;
?>
