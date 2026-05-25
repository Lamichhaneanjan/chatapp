<?php
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode([]);
    exit;
}

$users = getAllUsers($pdo, $_SESSION['user_id']);
echo json_encode($users);
?>