<?php
session_start();

$host = 'localhost';
$dbname = 'social_chat';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Database Connection Failed: " . $e->getMessage());
}

function updateUserStatus($pdo, $userId, $status) {
    $stmt = $pdo->prepare("UPDATE users SET status = ?, last_seen = NOW() WHERE id = ?");
    $stmt->execute([$status, $userId]);
}

// Auto-add new user as friend to all existing users
function addUserToAllFriendsLists($pdo, $newUserId) {
    // Get all existing users
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id != ?");
    $stmt->execute([$newUserId]);
    $existingUsers = $stmt->fetchAll();
    
    // Add the new user as friend to all existing users
    foreach ($existingUsers as $user) {
        // Add to existing user's friends list
        $stmt = $pdo->prepare("INSERT IGNORE INTO friends (user_id, friend_id, status) VALUES (?, ?, 'accepted')");
        $stmt->execute([$user['id'], $newUserId]);
        
        // Add existing user to new user's friends list
        $stmt = $pdo->prepare("INSERT IGNORE INTO friends (user_id, friend_id, status) VALUES (?, ?, 'accepted')");
        $stmt->execute([$newUserId, $user['id']]);
    }
}

function getAllUsers($pdo, $currentUserId) {
    $stmt = $pdo->prepare("
        SELECT u.id, u.username, u.full_name, u.avatar, u.status, u.last_seen,
            (SELECT COUNT(*) FROM messages WHERE sender_id = u.id AND receiver_id = ? AND is_read = 0) as unread_count,
            (SELECT message FROM messages WHERE (sender_id = ? AND receiver_id = u.id) OR (sender_id = u.id AND receiver_id = ?) ORDER BY created_at DESC LIMIT 1) as last_message
        FROM users u
        WHERE u.id != ?
        ORDER BY u.status = 'online' DESC, u.full_name ASC
    ");
    $stmt->execute([$currentUserId, $currentUserId, $currentUserId, $currentUserId]);
    return $stmt->fetchAll();
}
?>