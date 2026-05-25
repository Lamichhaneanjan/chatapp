<?php
require_once 'config.php';

$data = json_decode(file_get_contents('php://input'), true);
$status = $data['status'] ?? 'offline';

if (isset($_SESSION['user_id'])) {
    updateUserStatus($pdo, $_SESSION['user_id'], $status);
}
?>