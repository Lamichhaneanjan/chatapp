<?php
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode([]);
    exit;
}

$userId = $_SESSION['user_id'];
$withUser = isset($_GET['with']) ? (int)$_GET['with'] : 0;

$stmt = $pdo->prepare("
    SELECT m.*, u.full_name as sender_name 
    FROM messages m
    JOIN users u ON m.sender_id = u.id
    WHERE (sender_id = ? AND receiver_id = ?) 
       OR (sender_id = ? AND receiver_id = ?)
    ORDER BY m.created_at ASC
    LIMIT 200
");
$stmt->execute([$userId, $withUser, $withUser, $userId]);
$messages = $stmt->fetchAll();

echo json_encode($messages);
?>