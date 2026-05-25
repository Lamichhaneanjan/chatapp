<?php
require_once 'config.php';

// Handle logout
if (isset($_GET['logout'])) {
    if (isset($_SESSION['user_id'])) {
        updateUserStatus($pdo, $_SESSION['user_id'], 'offline');
    }
    session_destroy();
    header("Location: index.php");
    exit;
}

// Handle registration
if (isset($_POST['register'])) {
    $username = trim($_POST['reg_username']);
    $email = trim($_POST['reg_email']);
    $full_name = trim($_POST['reg_fullname']);
    $password = password_hash($_POST['reg_password'], PASSWORD_DEFAULT);
    
    try {
        // Check if username or email exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        
        if ($stmt->rowCount() > 0) {
            $reg_error = "Username or email already exists!";
        } else {
            // Insert new user
            $stmt = $pdo->prepare("INSERT INTO users (username, email, full_name, password, status, last_seen) VALUES (?, ?, ?, ?, 'online', NOW())");
            $stmt->execute([$username, $email, $full_name, $password]);
            $newUserId = $pdo->lastInsertId();
            
            // Add to all friends lists
            addUserToAllFriendsLists($pdo, $newUserId);
            
            // Auto login
            $_SESSION['user_id'] = $newUserId;
            $_SESSION['username'] = $username;
            $_SESSION['full_name'] = $full_name;
            
            header("Location: index.php");
            exit;
        }
    } catch(PDOException $e) {
        $reg_error = "Registration failed: " . $e->getMessage();
    }
}

// Handle login
if (isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['avatar'] = $user['avatar'];
        
        updateUserStatus($pdo, $user['id'], 'online');
        header("Location: index.php");
        exit;
    } else {
        $error = "Invalid username or password!";
    }
}

// If logged in, show chat interface
if (isset($_SESSION['user_id'])) {
    $currentUserId = $_SESSION['user_id'];
    $currentUserName = $_SESSION['full_name'];
    $currentUserAvatar = $_SESSION['avatar'] ?? substr($currentUserName, 0, 2);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Social Chat - <?php echo htmlspecialchars($currentUserName); ?></title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body {
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                background: #f0f2f5;
                height: 100vh;
            }
            .chat-app {
                display: flex;
                height: 100vh;
                max-width: 1400px;
                margin: 0 auto;
                background: white;
            }
            .sidebar {
                width: 350px;
                background: white;
                border-right: 1px solid #e9ecef;
                display: flex;
                flex-direction: column;
            }
            .current-user {
                padding: 20px;
                background: white;
                border-bottom: 1px solid #e9ecef;
                display: flex;
                align-items: center;
                justify-content: space-between;
            }
            .user-info {
                display: flex;
                align-items: center;
                gap: 15px;
            }
            .avatar {
                width: 50px;
                height: 50px;
                background: linear-gradient(135deg, #667eea, #764ba2);
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                color: white;
                font-weight: bold;
                font-size: 1.2rem;
            }
            .user-details h3 { font-size: 1rem; color: #2d3436; }
            .online-status { font-size: 0.7rem; color: #00b894; display: flex; align-items: center; gap: 5px; }
            .logout-btn {
                padding: 8px 16px;
                background: #dc3545;
                color: white;
                border: none;
                border-radius: 8px;
                cursor: pointer;
            }
            .search-bar { padding: 15px; border-bottom: 1px solid #e9ecef; }
            .search-bar input {
                width: 100%;
                padding: 10px;
                border: 1px solid #ddd;
                border-radius: 20px;
                outline: none;
            }
            .users-header {
                padding: 15px 20px;
                font-weight: 600;
                color: #6c757d;
                border-bottom: 1px solid #e9ecef;
                display: flex;
                justify-content: space-between;
            }
            .user-list { flex: 1; overflow-y: auto; }
            .user-item {
                display: flex;
                align-items: center;
                gap: 15px;
                padding: 12px 20px;
                cursor: pointer;
                transition: all 0.2s;
                border-left: 3px solid transparent;
            }
            .user-item:hover { background: #f8f9fa; }
            .user-item.active {
                background: #e7f5ff;
                border-left-color: #667eea;
            }
            .user-avatar {
                width: 45px;
                height: 45px;
                background: #dee2e6;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-weight: bold;
                position: relative;
            }
            .online-dot {
                width: 12px;
                height: 12px;
                background: #00b894;
                border-radius: 50%;
                position: absolute;
                bottom: 0;
                right: 0;
                border: 2px solid white;
            }
            .user-info-text { flex: 1; }
            .user-name { font-weight: 600; color: #2d3436; }
            .user-status { font-size: 0.7rem; color: #6c757d; }
            .last-message { font-size: 0.7rem; color: #adb5bd; margin-top: 3px; }
            .unread-badge {
                background: #667eea;
                color: white;
                border-radius: 50%;
                padding: 2px 6px;
                font-size: 10px;
                font-weight: bold;
            }
            .chat-area {
                flex: 1;
                display: flex;
                flex-direction: column;
                background: #f8f9fa;
            }
            .chat-header {
                padding: 15px 25px;
                background: white;
                border-bottom: 1px solid #e9ecef;
                display: flex;
                align-items: center;
                gap: 15px;
            }
            .messages-area {
                flex: 1;
                overflow-y: auto;
                padding: 20px;
                display: flex;
                flex-direction: column;
                gap: 10px;
            }
            .message {
                max-width: 65%;
                display: flex;
                flex-direction: column;
                animation: fadeIn 0.3s ease;
            }
            @keyframes fadeIn {
                from { opacity: 0; transform: translateY(10px); }
                to { opacity: 1; transform: translateY(0); }
            }
            .message.sent { align-self: flex-end; }
            .message.received { align-self: flex-start; }
            .message-bubble {
                padding: 10px 15px;
                border-radius: 18px;
                font-size: 0.9rem;
                word-wrap: break-word;
            }
            .sent .message-bubble {
                background: #667eea;
                color: white;
                border-bottom-right-radius: 4px;
            }
            .received .message-bubble {
                background: white;
                color: #2d3436;
                border-bottom-left-radius: 4px;
                box-shadow: 0 1px 2px rgba(0,0,0,0.1);
            }
            .message-time { font-size: 0.65rem; margin-top: 5px; color: #adb5bd; }
            .input-area {
                padding: 20px;
                background: white;
                border-top: 1px solid #e9ecef;
                display: flex;
                gap: 10px;
            }
            #messageInput {
                flex: 1;
                padding: 12px 18px;
                border: 1px solid #dee2e6;
                border-radius: 25px;
                outline: none;
            }
            #messageInput:focus { border-color: #667eea; }
            .send-btn {
                background: #667eea;
                border: none;
                color: white;
                padding: 12px 28px;
                border-radius: 25px;
                cursor: pointer;
            }
            .empty-chat {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                height: 100%;
                color: #adb5bd;
                text-align: center;
            }
            .typing-indicator {
                padding: 5px 20px;
                font-size: 12px;
                color: #6c757d;
                font-style: italic;
            }
        </style>
    </head>
    <body>
    <div class="chat-app">
        <div class="sidebar">
            <div class="current-user">
                <div class="user-info">
                    <div class="avatar"><?php echo htmlspecialchars(substr($currentUserName, 0, 2)); ?></div>
                    <div class="user-details">
                        <h3><?php echo htmlspecialchars($currentUserName); ?></h3>
                        <div class="online-status">🟢 Online</div>
                    </div>
                </div>
                <a href="?logout=1" class="logout-btn">Logout</a>
            </div>
            <div class="search-bar">
                <input type="text" id="searchInput" placeholder="🔍 Search users...">
            </div>
            <div class="users-header">
                <span>👥 All Users</span>
                <span id="userCount">0</span>
            </div>
            <div class="user-list" id="userList"></div>
        </div>

        <div class="chat-area">
            <div class="chat-header" id="chatHeader" style="display: none;">
                <div class="avatar" id="chatAvatar">👤</div>
                <div>
                    <h2 id="chatName">Select a user</h2>
                    <div id="chatStatus" style="font-size: 0.75rem; color: #6c757d;"></div>
                </div>
            </div>
            <div class="messages-area" id="messagesArea">
                <div class="empty-chat">💬 Select a user from the left to start chatting</div>
            </div>
            <div class="typing-indicator" id="typingIndicator"></div>
            <div class="input-area">
                <input type="text" id="messageInput" placeholder="Type a message...">
                <button class="send-btn" id="sendBtn">Send →</button>
            </div>
        </div>
    </div>

    <script>
        const currentUserId = <?php echo $currentUserId; ?>;
        let currentChatUserId = null;
        let refreshInterval = null;
        
        async function loadUsers() {
            try {
                const response = await fetch('get_users.php');
                const users = await response.json();
                renderUsers(users);
                document.getElementById('userCount').innerText = users.length;
            } catch (error) {
                console.error('Error loading users:', error);
            }
        }
        
        function renderUsers(users) {
            const container = document.getElementById('userList');
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            
            const filtered = users.filter(u => 
                u.full_name.toLowerCase().includes(searchTerm) || 
                u.username.toLowerCase().includes(searchTerm)
            );
            
            if (filtered.length === 0) {
                container.innerHTML = '<div style="padding: 20px; text-align: center; color: #999;">No users found</div>';
                return;
            }
            
            container.innerHTML = filtered.map(user => `
                <div class="user-item ${currentChatUserId === user.id ? 'active' : ''}" onclick="selectUser(${user.id}, '${escapeHtml(user.full_name)}', '${escapeHtml(user.avatar)}', '${user.status}')">
                    <div class="user-avatar">
                        ${escapeHtml(user.avatar || user.full_name.charAt(0))}
                        ${user.status === 'online' ? '<div class="online-dot"></div>' : ''}
                    </div>
                    <div class="user-info-text">
                        <div class="user-name">${escapeHtml(user.full_name)}</div>
                        <div class="user-status">
                            ${user.status === 'online' ? '🟢 Online' : (user.status === 'away' ? '🟡 Away' : '⚫ Offline')}
                        </div>
                        ${user.last_message ? `<div class="last-message">${escapeHtml(user.last_message.substring(0, 30))}</div>` : ''}
                    </div>
                    ${user.unread_count > 0 ? `<div class="unread-badge">${user.unread_count}</div>` : ''}
                </div>
            `).join('');
        }
        
        function selectUser(id, name, avatar, status) {
            currentChatUserId = id;
            document.getElementById('chatHeader').style.display = 'flex';
            document.getElementById('chatName').innerHTML = name;
            document.getElementById('chatAvatar').innerHTML = avatar;
            document.getElementById('chatStatus').innerHTML = status === 'online' ? '🟢 Online' : '⚫ Offline';
            
            loadMessages();
            markAsRead(id);
            
            if (refreshInterval) clearInterval(refreshInterval);
            refreshInterval = setInterval(() => {
                loadMessages();
                loadUsers();
            }, 3000);
        }
        
        async function loadMessages() {
            if (!currentChatUserId) return;
            try {
                const response = await fetch(`get_messages.php?with=${currentChatUserId}&_=${Date.now()}`);
                const messages = await response.json();
                renderMessages(messages);
            } catch (error) {
                console.error('Error loading messages:', error);
            }
        }
        
        async function sendMessage() {
            const messageText = document.getElementById('messageInput').value.trim();
            if (!messageText) return;
            if (!currentChatUserId) {
                alert('Please select a user first');
                return;
            }
            
            try {
                const response = await fetch('send_message.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        receiver_id: currentChatUserId,
                        message: messageText
                    })
                });
                
                const result = await response.json();
                if (result.success) {
                    document.getElementById('messageInput').value = '';
                    await loadMessages();
                    loadUsers();
                } else {
                    alert('Error: ' + result.error);
                }
            } catch (error) {
                alert('Error sending message');
            }
        }
        
        function renderMessages(messages) {
            const container = document.getElementById('messagesArea');
            if (!messages || messages.length === 0) {
                container.innerHTML = '<div class="empty-chat">💬 No messages yet. Say hello!</div>';
                return;
            }
            
            let html = '';
            for (const msg of messages) {
                const isSent = msg.sender_id == currentUserId;
                const bubbleClass = isSent ? 'sent' : 'received';
                const timeStr = new Date(msg.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                html += `
                    <div class="message ${bubbleClass}">
                        <div class="message-bubble">
                            ${!isSent ? `<strong>${escapeHtml(msg.sender_name)}</strong><br>` : ''}
                            ${escapeHtml(msg.message)}
                            <div class="message-time">${timeStr}</div>
                        </div>
                    </div>
                `;
            }
            container.innerHTML = html;
            container.scrollTop = container.scrollHeight;
        }
        
        async function markAsRead(userId) {
            try {
                await fetch('mark_read.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ sender_id: userId })
                });
            } catch (error) {}
        }
        
        function escapeHtml(text) {
            if (!text) return '';
            return String(text).replace(/[&<>]/g, function(m) {
                if (m === '&') return '&amp;';
                if (m === '<') return '&lt;';
                if (m === '>') return '&gt;';
                return m;
            });
        }
        
        document.getElementById('sendBtn').onclick = sendMessage;
        document.getElementById('messageInput').onkeypress = (e) => {
            if (e.key === 'Enter') sendMessage();
        };
        document.getElementById('searchInput').oninput = loadUsers;
        
        loadUsers();
        setInterval(() => loadUsers(), 5000);
        
        window.addEventListener('beforeunload', () => {
            navigator.sendBeacon('update_status.php', JSON.stringify({ status: 'offline' }));
        });
    </script>
    </body>
    </html>
    <?php
    exit;
}
?>

<!-- Login/Register Page -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Social Chat - Login / Register</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .container {
            max-width: 450px;
            width: 100%;
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 30px;
            border-bottom: 2px solid #eee;
        }
        .tab {
            flex: 1;
            text-align: center;
            padding: 10px;
            cursor: pointer;
            font-weight: 600;
            color: #666;
            transition: all 0.3s;
        }
        .tab.active {
            color: #667eea;
            border-bottom: 2px solid #667eea;
            margin-bottom: -2px;
        }
        .form {
            display: none;
        }
        .form.active {
            display: block;
        }
        .input-group {
            margin-bottom: 20px;
        }
        .input-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 14px;
            outline: none;
        }
        .input-group input:focus {
            border-color: #667eea;
        }
        button {
            width: 100%;
            padding: 12px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            cursor: pointer;
            font-weight: 600;
        }
        button:hover { background: #5a67d8; }
        .error {
            background: #fee;
            color: #c00;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
        }
        .success {
            background: #e8f5e9;
            color: #2e7d32;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
        }
        h2 { text-align: center; margin-bottom: 20px; color: #2d3436; }
    </style>
</head>
<body>
<div class="container">
    <h2>💬 Social Chat</h2>
    <div class="tabs">
        <div class="tab active" onclick="showTab('login')">Login</div>
        <div class="tab" onclick="showTab('register')">Register</div>
    </div>
    
    <?php if (isset($error)): ?>
        <div class="error"><?php echo $error; ?></div>
    <?php endif; ?>
    <?php if (isset($reg_error)): ?>
        <div class="error"><?php echo $reg_error; ?></div>
    <?php endif; ?>
    
    <!-- Login Form -->
    <form method="POST" class="form active" id="loginForm">
        <div class="input-group">
            <input type="text" name="username" placeholder="Username or Email" required>
        </div>
        <div class="input-group">
            <input type="password" name="password" placeholder="Password" required>
        </div>
        <button type="submit" name="login">Login</button>
    </form>
    
    <!-- Register Form -->
    <form method="POST" class="form" id="registerForm">
        <div class="input-group">
            <input type="text" name="reg_fullname" placeholder="Full Name" required>
        </div>
        <div class="input-group">
            <input type="text" name="reg_username" placeholder="Username" required>
        </div>
        <div class="input-group">
            <input type="email" name="reg_email" placeholder="Email" required>
        </div>
        <div class="input-group">
            <input type="password" name="reg_password" placeholder="Password" required>
        </div>
        <button type="submit" name="register">Create Account</button>
    </form>
</div>

<script>
    function showTab(tab) {
        document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
        document.querySelectorAll('.form').forEach(f => f.classList.remove('active'));
        
        if (tab === 'login') {
            document.querySelector('.tab:first-child').classList.add('active');
            document.getElementById('loginForm').classList.add('active');
        } else {
            document.querySelector('.tab:last-child').classList.add('active');
            document.getElementById('registerForm').classList.add('active');
        }
    }
</script>
</body>
</html>