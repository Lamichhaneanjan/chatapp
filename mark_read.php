<?php
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false]);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$senderId = $data['sender_id'] ?? 0;
$userId = $_SESSION['user_id'];

$stmt = $pdo->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ?");
$stmt->execute([$senderId, $userId]);

echo json_encode(['success' => true]);
?>