<?php
session_start();

// Database configuration
$host = 'localhost';
$dbname = 'dbzvzuwkikwhz2';
$username = 'ui2l7qdzubiqm';
$password = 'da0yqxeahvvr';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Initialize database tables
function initializeDatabase($pdo) {
    $tables = [
        "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) UNIQUE NOT NULL,
            email VARCHAR(100) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            first_name VARCHAR(50) NOT NULL,
            last_name VARCHAR(50) NOT NULL,
            bio TEXT,
            profile_picture VARCHAR(255) DEFAULT 'default-avatar.png',
            cover_photo VARCHAR(255) DEFAULT 'default-cover.jpg',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        
        "CREATE TABLE IF NOT EXISTS posts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            content TEXT NOT NULL,
            image VARCHAR(255),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )",
        
        "CREATE TABLE IF NOT EXISTS friendships (
            id INT AUTO_INCREMENT PRIMARY KEY,
            requester_id INT NOT NULL,
            addressee_id INT NOT NULL,
            status ENUM('pending', 'accepted', 'declined') DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (addressee_id) REFERENCES users(id) ON DELETE CASCADE,
            UNIQUE KEY unique_friendship (requester_id, addressee_id)
        )",
        
        "CREATE TABLE IF NOT EXISTS likes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            post_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
            UNIQUE KEY unique_like (user_id, post_id)
        )",
        
        "CREATE TABLE IF NOT EXISTS comments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            post_id INT NOT NULL,
            content TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
        )",
        
        "CREATE TABLE IF NOT EXISTS messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sender_id INT NOT NULL,
            receiver_id INT NOT NULL,
            message TEXT NOT NULL,
            is_read BOOLEAN DEFAULT FALSE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE
        )"
    ];
    
    foreach ($tables as $table) {
        $pdo->exec($table);
    }
}

initializeDatabase($pdo);

// Helper functions
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getCurrentUser($pdo) {
    if (!isLoggedIn()) return null;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function timeAgo($datetime) {
    $time = time() - strtotime($datetime);
    if ($time < 60) return 'Just now';
    if ($time < 3600) return floor($time/60) . 'm ago';
    if ($time < 86400) return floor($time/3600) . 'h ago';
    if ($time < 2592000) return floor($time/86400) . 'd ago';
    return date('M j, Y', strtotime($datetime));
}

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'register':
            $username = trim($_POST['username']);
            $email = trim($_POST['email']);
            $password = $_POST['password'];
            $first_name = trim($_POST['first_name']);
            $last_name = trim($_POST['last_name']);
            
            if (strlen($password) < 6) {
                echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters']);
                exit;
            }
            
            try {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, email, password, first_name, last_name) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$username, $email, $hashed_password, $first_name, $last_name]);
                echo json_encode(['success' => true, 'message' => 'Registration successful']);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Username or email already exists']);
            }
            exit;
            
        case 'login':
            $username = trim($_POST['username']);
            $password = $_POST['password'];
            
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
            $stmt->execute([$username, $username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                echo json_encode(['success' => true, 'message' => 'Login successful']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
            }
            exit;
            
        case 'create_post':
            if (!isLoggedIn()) {
                echo json_encode(['success' => false, 'message' => 'Not logged in']);
                exit;
            }
            
            $content = trim($_POST['content']);
            if (empty($content)) {
                echo json_encode(['success' => false, 'message' => 'Post content cannot be empty']);
                exit;
            }
            
            $stmt = $pdo->prepare("INSERT INTO posts (user_id, content) VALUES (?, ?)");
            $stmt->execute([$_SESSION['user_id'], $content]);
            echo json_encode(['success' => true, 'message' => 'Post created successfully']);
            exit;
            
        case 'like_post':
            if (!isLoggedIn()) {
                echo json_encode(['success' => false]);
                exit;
            }
            
            $post_id = $_POST['post_id'];
            $stmt = $pdo->prepare("SELECT * FROM likes WHERE user_id = ? AND post_id = ?");
            $stmt->execute([$_SESSION['user_id'], $post_id]);
            
            if ($stmt->rowCount() > 0) {
                $stmt = $pdo->prepare("DELETE FROM likes WHERE user_id = ? AND post_id = ?");
                $stmt->execute([$_SESSION['user_id'], $post_id]);
                $liked = false;
            } else {
                $stmt = $pdo->prepare("INSERT INTO likes (user_id, post_id) VALUES (?, ?)");
                $stmt->execute([$_SESSION['user_id'], $post_id]);
                $liked = true;
            }
            
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM likes WHERE post_id = ?");
            $stmt->execute([$post_id]);
            $likes_count = $stmt->fetch()['count'];
            
            echo json_encode(['success' => true, 'liked' => $liked, 'likes_count' => $likes_count]);
            exit;
            
        case 'add_comment':
            if (!isLoggedIn()) {
                echo json_encode(['success' => false]);
                exit;
            }
            
            $post_id = $_POST['post_id'];
            $content = trim($_POST['content']);
            
            if (empty($content)) {
                echo json_encode(['success' => false, 'message' => 'Comment cannot be empty']);
                exit;
            }
            
            $stmt = $pdo->prepare("INSERT INTO comments (user_id, post_id, content) VALUES (?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $post_id, $content]);
            echo json_encode(['success' => true]);
            exit;
            
        case 'send_friend_request':
            if (!isLoggedIn()) {
                echo json_encode(['success' => false]);
                exit;
            }
            
            $addressee_id = $_POST['user_id'];
            
            try {
                $stmt = $pdo->prepare("INSERT INTO friendships (requester_id, addressee_id) VALUES (?, ?)");
                $stmt->execute([$_SESSION['user_id'], $addressee_id]);
                echo json_encode(['success' => true, 'message' => 'Friend request sent']);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Request already sent']);
            }
            exit;
            
        case 'respond_friend_request':
            if (!isLoggedIn()) {
                echo json_encode(['success' => false]);
                exit;
            }
            
            $friendship_id = $_POST['friendship_id'];
            $response = $_POST['response']; // 'accepted' or 'declined'
            
            $stmt = $pdo->prepare("UPDATE friendships SET status = ? WHERE id = ? AND addressee_id = ?");
            $stmt->execute([$response, $friendship_id, $_SESSION['user_id']]);
            echo json_encode(['success' => true]);
            exit;
            
        case 'send_message':
            if (!isLoggedIn()) {
                echo json_encode(['success' => false]);
                exit;
            }
            
            $receiver_id = $_POST['receiver_id'];
            $message = trim($_POST['message']);
            
            if (empty($message)) {
                echo json_encode(['success' => false, 'message' => 'Message cannot be empty']);
                exit;
            }
            
            $stmt = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, message) VALUES (?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $receiver_id, $message]);
            echo json_encode(['success' => true]);
            exit;
            
        case 'get_messages':
            if (!isLoggedIn()) {
                echo json_encode(['success' => false]);
                exit;
            }
            
            $other_user_id = $_POST['user_id'];
            $stmt = $pdo->prepare("
                SELECT m.*, u.first_name, u.last_name 
                FROM messages m 
                JOIN users u ON m.sender_id = u.id 
                WHERE (m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?)
                ORDER BY m.created_at ASC
            ");
            $stmt->execute([$_SESSION['user_id'], $other_user_id, $other_user_id, $_SESSION['user_id']]);
            $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Mark messages as read
            $stmt = $pdo->prepare("UPDATE messages SET is_read = TRUE WHERE sender_id = ? AND receiver_id = ?");
            $stmt->execute([$other_user_id, $_SESSION['user_id']]);
            
            echo json_encode(['success' => true, 'messages' => $messages]);
            exit;
    }
}

// Handle logout
if (isset($_GET['action']) && $_GET['action'] == 'logout') {
    session_destroy();
    header('Location: index.php');
    exit;
}

$current_user = getCurrentUser($pdo);
$page = $_GET['page'] ?? 'home';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SocialConnect - Connect with Friends</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #f0f2f5;
            line-height: 1.6;
        }
        
        /* Header */
        .header {
            background: #1877f2;
            padding: 10px 0;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            position: fixed;
            top: 0;
            width: 100%;
            z-index: 1000;
        }
        
        .header-content {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 20px;
        }
        
        .logo {
            color: white;
            font-size: 28px;
            font-weight: bold;
            text-decoration: none;
        }
        
        .search-bar {
            flex: 1;
            max-width: 400px;
            margin: 0 20px;
        }
        
        .search-bar input {
            width: 100%;
            padding: 10px 15px;
            border: none;
            border-radius: 20px;
            font-size: 16px;
            background: rgba(255,255,255,0.2);
            color: white;
            placeholder-color: rgba(255,255,255,0.7);
        }
        
        .search-bar input::placeholder {
            color: rgba(255,255,255,0.7);
        }
        
        .nav-items {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .nav-item {
            color: white;
            text-decoration: none;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 5px;
            padding: 8px 12px;
            border-radius: 8px;
            transition: background 0.3s;
        }
        
        .nav-item:hover {
            background: rgba(255,255,255,0.1);
        }
        
        /* Main Container */
        .main-container {
            max-width: 1200px;
            margin: 80px auto 20px;
            padding: 0 20px;
            display: grid;
            grid-template-columns: 1fr 2fr 1fr;
            gap: 20px;
        }
        
        /* Login/Register Forms */
        .auth-container {
            max-width: 400px;
            margin: 100px auto;
            padding: 20px;
        }
        
        .auth-form {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 16px;
        }
        
        .btn {
            background: #1877f2;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            width: 100%;
            transition: background 0.3s;
        }
        
        .btn:hover {
            background: #166fe5;
        }
        
        .btn-secondary {
            background: #42b883;
            margin-top: 10px;
        }
        
        .btn-secondary:hover {
            background: #369870;
        }
        
        /* Sidebar */
        .sidebar {
            background: white;
            border-radius: 8px;
            padding: 20px;
            height: fit-content;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .sidebar h3 {
            margin-bottom: 15px;
            color: #333;
        }
        
        .sidebar-item {
            display: flex;
            align-items: center;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 5px;
            cursor: pointer;
            transition: background 0.3s;
        }
        
        .sidebar-item:hover {
            background: #f0f2f5;
        }
        
        .sidebar-item i {
            margin-right: 12px;
            width: 20px;
            color: #1877f2;
        }
        
        /* Feed */
        .feed {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        
        .post-composer {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .post-composer textarea {
            width: 100%;
            padding: 15px;
            border: none;
            resize: none;
            font-size: 16px;
            font-family: inherit;
            outline: none;
            background: #f0f2f5;
            border-radius: 20px;
        }
        
        .post-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 15px;
        }
        
        /* Posts */
        .post {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .post-header {
            display: flex;
            align-items: center;
            padding: 15px 20px 10px;
        }
        
        .profile-pic {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            margin-right: 12px;
        }
        
        .post-info h4 {
            font-weight: 600;
            margin-bottom: 2px;
        }
        
        .post-time {
            color: #65676b;
            font-size: 13px;
        }
        
        .post-content {
            padding: 0 20px 15px;
            font-size: 15px;
            line-height: 1.5;
        }
        
        .post-actions {
            border-top: 1px solid #e4e6ea;
            display: flex;
            justify-content: space-around;
        }
        
        .post-action {
            flex: 1;
            padding: 12px;
            text-align: center;
            cursor: pointer;
            color: #65676b;
            transition: background 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        
        .post-action:hover {
            background: #f0f2f5;
        }
        
        .post-action.liked {
            color: #1877f2;
        }
        
        .comments-section {
            border-top: 1px solid #e4e6ea;
            padding: 15px 20px;
            background: #f8f9fa;
        }
        
        .comment {
            display: flex;
            margin-bottom: 12px;
            align-items: flex-start;
        }
        
        .comment-content {
            background: #e4e6ea;
            padding: 8px 12px;
            border-radius: 16px;
            margin-left: 8px;
            flex: 1;
        }
        
        .comment-author {
            font-weight: 600;
            font-size: 13px;
            margin-bottom: 2px;
        }
        
        .add-comment {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 10px;
        }
        
        .add-comment input {
            flex: 1;
            padding: 8px 12px;
            border: 1px solid #ccd0d5;
            border-radius: 16px;
            font-size: 14px;
        }
        
        /* Right Sidebar */
        .right-sidebar {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        
        .friends-list, .friend-requests {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .friend-item, .request-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #e4e6ea;
        }
        
        .friend-info {
            display: flex;
            align-items: center;
        }
        
        .friend-actions {
            display: flex;
            gap: 8px;
        }
        
        .btn-small {
            padding: 6px 12px;
            font-size: 14px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            transition: background 0.3s;
        }
        
        .btn-accept {
            background: #1877f2;
            color: white;
        }
        
        .btn-decline {
            background: #e4e6ea;
            color: #333;
        }
        
        /* Chat Modal */
        .chat-modal {
            position: fixed;
            bottom: 0;
            right: 20px;
            width: 350px;
            height: 500px;
            background: white;
            border-radius: 8px 8px 0 0;
            box-shadow: 0 -2px 10px rgba(0,0,0,0.1);
            display: none;
            flex-direction: column;
        }
        
        .chat-header {
            background: #1877f2;
            color: white;
            padding: 15px;
            border-radius: 8px 8px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 15px;
        }
        
        .message {
            margin-bottom: 15px;
            display: flex;
        }
        
        .message.sent {
            justify-content: flex-end;
        }
        
        .message-content {
            max-width: 70%;
            padding: 8px 12px;
            border-radius: 16px;
            font-size: 14px;
        }
        
        .message.received .message-content {
            background: #e4e6ea;
        }
        
        .message.sent .message-content {
            background: #1877f2;
            color: white;
        }
        
        .chat-input {
            padding: 15px;
            border-top: 1px solid #e4e6ea;
            display: flex;
            gap: 10px;
        }
        
        .chat-input input {
            flex: 1;
            padding: 8px 12px;
            border: 1px solid #ccd0d5;
            border-radius: 16px;
            font-size: 14px;
        }
        
        .chat-input button {
            background: #1877f2;
            color: white;
            border: none;
            border-radius: 50%;
            width: 35px;
            height: 35px;
            cursor: pointer;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .main-container {
                grid-template-columns: 1fr;
                margin-top: 70px;
            }
            
            .search-bar {
                display: none;
            }
            
            .header-content {
                padding: 0 15px;
            }
            
            .nav-items .nav-item {
                font-size: 14px;
                padding: 6px 8px;
            }
            
            .chat-modal {
                width: 100%;
                right: 0;
                height: 400px;
            }
        }
        
        .hidden {
            display: none !important;
        }
        
        .alert {
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 6px;
            font-size: 14px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
    </style>
</head>
<body>
    <?php if (!isLoggedIn()): ?>
        <!-- Login/Register Page -->
        <div class="auth-container">
            <div class="auth-form" id="loginForm">
                <h2 style="text-align: center; margin-bottom: 20px; color: #1877f2;">Login to SocialConnect</h2>
                <div id="loginAlert"></div>
                <form id="loginFormElement">
                    <div class="form-group">
                        <input type="text" name="username" placeholder="Username or Email" required>
                    </div>
                    <div class="form-group">
                        <input type="password" name="password" placeholder="Password" required>
                    </div>
                    <button type="submit" class="btn">Log In</button>
                </form>
                <button class="btn btn-secondary" onclick="toggleForms()">Create New Account</button>
            </div>
            
            <div class="auth-form hidden" id="registerForm">
                <h2 style="text-align: center; margin-bottom: 20px; color: #42b883;">Sign Up for SocialConnect</h2>
                <div id="registerAlert"></div>
                <form id="registerFormElement">
                    <div class="form-group">
                        <input type="text" name="first_name" placeholder="First Name" required>
                    </div>
                    <div class="form-group">
                        <input type="text" name="last_name" placeholder="Last Name" required>
                    </div>
                    <div class="form-group">
                        <input type="text" name="username" placeholder="Username" required>
                    </div>
                    <div class="form-group">
                        <input type="email" name="email" placeholder="Email" required>
                    </div>
                    <div class="form-group">
                        <input type="password" name="password" placeholder="Password (min 6 chars)" required>
                    </div>
                    <button type="submit" class="btn">Sign Up</button>
                </form>
                <button class="btn btn-secondary" onclick="toggleForms()">Already have an account?</button>
            </div>
        </div>
    <?php else: ?>
        <!-- Main App -->
        <header class="header">
            <div class="header-content">
                <a href="?page=home" class="logo">SocialConnect</a>
                <div class="search-bar">
                    <input type="text" placeholder="Search SocialConnect" id="searchInput">
                </div>
                <div class="nav-items">
                    <a href="?page=home" class="nav-item">
                        <i class="fas fa-home"></i> Home
                    </a>
                    <a href="?page=profile" class="nav-item">
                        <i class="fas fa-user"></i> Profile
                    </a>
                    <a href="?page=friends" class="nav-item">
                        <i class="fas fa-users"></i> Friends
                    </a>
                    <a href="?page=messages" class="nav-item">
                        <i class="fas fa-comments"></i> Messages
                    </a>
                    <a href="?action=logout" class="nav-item">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </header>
        
        <div class="main-container">
            <!-- Left Sidebar -->
            <aside class="sidebar">
                <h3>Quick Access</h3>
                <div class="sidebar-item" onclick="location.href='?page=messages'">
                    <i class="fas fa-envelope"></i>
                    Messages
                </div>
                <div class="sidebar-item">
                    <i class="fas fa-bookmark"></i>
                    Saved Posts
                </div>
                <div class="sidebar-item">
                    <i class="fas fa-calendar"></i>
                    Events
                </div>
                <div class="sidebar-item">
                    <i class="fas fa-photo-video"></i>
                    Photos
                </div>
            </aside>
            
            <!-- Main Feed -->
            <main class="feed">
                <?php if ($page == 'home'): ?>
                    <!-- Post Composer -->
                    <div class="post-composer">
                        <div style="display: flex; align-items: center; margin-bottom: 15px;">
                            <div class="profile-pic">
                                <?= strtoupper(substr($current_user['first_name'], 0, 1)) ?>
                            </div>
                            <div style="flex: 1;">
                                <textarea id="postContent" placeholder="What's on your mind, <?= htmlspecialchars($current_user['first_name']) ?>?" rows="3"></textarea>
                            </div>
                        </div>
                        <div class="post-actions">
                            <div style="display: flex; gap: 15px;">
                                <span style="color: #65676b; cursor: pointer;"><i class="fas fa-photo-video"></i> Photo/Video</span>
                                <span style="color: #65676b; cursor: pointer;"><i class="fas fa-smile"></i> Feeling/Activity</span>
                            </div>
                            <button class="btn" onclick="createPost()">Post</button>
                        </div>
                    </div>
                    
                    <!-- Posts Feed -->
                    <div id="postsContainer">
                        <?php
                        // Get posts from friends and self
                        $stmt = $pdo->prepare("
                            SELECT DISTINCT p.*, u.first_name, u.last_name,
                                   (SELECT COUNT(*) FROM likes WHERE post_id = p.id) as likes_count,
                                   (SELECT COUNT(*) FROM likes WHERE post_id = p.id AND user_id = ?) as user_liked
                            FROM posts p 
                            JOIN users u ON p.user_id = u.id
                            LEFT JOIN friendships f ON (
                                (f.requester_id = ? AND f.addressee_id = p.user_id AND f.status = 'accepted') OR
                                (f.addressee_id = ? AND f.requester_id = p.user_id AND f.status = 'accepted') OR
                                p.user_id = ?
                            )
                            WHERE f.id IS NOT NULL OR p.user_id = ?
                            ORDER BY p.created_at DESC
                            LIMIT 20
                        ");
                        $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']]);
                        $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                        foreach ($posts as $post):
                        ?>
                        <div class="post" data-post-id="<?= $post['id'] ?>">
                            <div class="post-header">
                                <div class="profile-pic">
                                    <?= strtoupper(substr($post['first_name'], 0, 1)) ?>
                                </div>
                                <div class="post-info">
                                    <h4><?= htmlspecialchars($post['first_name'] . ' ' . $post['last_name']) ?></h4>
                                    <div class="post-time"><?= timeAgo($post['created_at']) ?></div>
                                </div>
                            </div>
                            <div class="post-content">
                                <?= nl2br(htmlspecialchars($post['content'])) ?>
                            </div>
                            <div class="post-actions">
                                <div class="post-action <?= $post['user_liked'] ? 'liked' : '' ?>" onclick="toggleLike(<?= $post['id'] ?>)">
                                    <i class="fas fa-thumbs-up"></i>
                                    <span class="likes-count"><?= $post['likes_count'] ?></span> Like
                                </div>
                                <div class="post-action" onclick="toggleComments(<?= $post['id'] ?>)">
                                    <i class="fas fa-comment"></i> Comment
                                </div>
                                <div class="post-action">
                                    <i class="fas fa-share"></i> Share
                                </div>
                            </div>
                            <div class="comments-section hidden" id="comments-<?= $post['id'] ?>">
                                <div class="comments-list">
                                    <?php
                                    $stmt_comments = $pdo->prepare("
                                        SELECT c.*, u.first_name, u.last_name 
                                        FROM comments c 
                                        JOIN users u ON c.user_id = u.id 
                                        WHERE c.post_id = ? 
                                        ORDER BY c.created_at ASC
                                    ");
                                    $stmt_comments->execute([$post['id']]);
                                    $comments = $stmt_comments->fetchAll(PDO::FETCH_ASSOC);
                                    
                                    foreach ($comments as $comment):
                                    ?>
                                    <div class="comment">
                                        <div class="profile-pic" style="width: 32px; height: 32px; font-size: 12px;">
                                            <?= strtoupper(substr($comment['first_name'], 0, 1)) ?>
                                        </div>
                                        <div class="comment-content">
                                            <div class="comment-author"><?= htmlspecialchars($comment['first_name'] . ' ' . $comment['last_name']) ?></div>
                                            <?= nl2br(htmlspecialchars($comment['content'])) ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="add-comment">
                                    <div class="profile-pic" style="width: 32px; height: 32px; font-size: 12px;">
                                        <?= strtoupper(substr($current_user['first_name'], 0, 1)) ?>
                                    </div>
                                    <input type="text" placeholder="Write a comment..." onkeypress="addComment(event, <?= $post['id'] ?>)">
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                <?php elseif ($page == 'profile'): ?>
                    <!-- Profile Page -->
                    <div class="post" style="text-align: center; padding: 40px 20px;">
                        <div class="profile-pic" style="width: 120px; height: 120px; font-size: 48px; margin: 0 auto 20px;">
                            <?= strtoupper(substr($current_user['first_name'], 0, 1)) ?>
                        </div>
                        <h2><?= htmlspecialchars($current_user['first_name'] . ' ' . $current_user['last_name']) ?></h2>
                        <p style="color: #65676b; margin: 10px 0;"><?= htmlspecialchars($current_user['bio'] ?? 'No bio added yet.') ?></p>
                        <p style="color: #65676b; font-size: 14px;">Joined <?= date('F Y', strtotime($current_user['created_at'])) ?></p>
                        <button class="btn" style="margin-top: 20px; width: auto;" onclick="editProfile()">Edit Profile</button>
                    </div>
                    
                    <!-- User's Posts -->
                    <div id="userPosts">
                        <?php
                        $stmt = $pdo->prepare("
                            SELECT p.*, 
                                   (SELECT COUNT(*) FROM likes WHERE post_id = p.id) as likes_count,
                                   (SELECT COUNT(*) FROM likes WHERE post_id = p.id AND user_id = ?) as user_liked
                            FROM posts p 
                            WHERE p.user_id = ?
                            ORDER BY p.created_at DESC
                        ");
                        $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
                        $user_posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                        foreach ($user_posts as $post):
                        ?>
                        <div class="post" data-post-id="<?= $post['id'] ?>">
                            <div class="post-header">
                                <div class="profile-pic">
                                    <?= strtoupper(substr($current_user['first_name'], 0, 1)) ?>
                                </div>
                                <div class="post-info">
                                    <h4><?= htmlspecialchars($current_user['first_name'] . ' ' . $current_user['last_name']) ?></h4>
                                    <div class="post-time"><?= timeAgo($post['created_at']) ?></div>
                                </div>
                            </div>
                            <div class="post-content">
                                <?= nl2br(htmlspecialchars($post['content'])) ?>
                            </div>
                            <div class="post-actions">
                                <div class="post-action <?= $post['user_liked'] ? 'liked' : '' ?>" onclick="toggleLike(<?= $post['id'] ?>)">
                                    <i class="fas fa-thumbs-up"></i>
                                    <span class="likes-count"><?= $post['likes_count'] ?></span> Like
                                </div>
                                <div class="post-action" onclick="toggleComments(<?= $post['id'] ?>)">
                                    <i class="fas fa-comment"></i> Comment
                                </div>
                                <div class="post-action" onclick="deletePost(<?= $post['id'] ?>)">
                                    <i class="fas fa-trash"></i> Delete
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                <?php elseif ($page == 'friends'): ?>
                    <!-- Friends Page -->
                    <div class="post">
                        <h2 style="padding: 20px; margin: 0; border-bottom: 1px solid #e4e6ea;">Friends & Connections</h2>
                        
                        <!-- Search Users -->
                        <div style="padding: 20px;">
                            <input type="text" id="userSearch" placeholder="Search for people..." style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 16px;" onkeyup="searchUsers()">
                        </div>
                        
                        <!-- Search Results -->
                        <div id="searchResults" style="padding: 0 20px;"></div>
                        
                        <!-- Current Friends -->
                        <div style="padding: 20px;">
                            <h3 style="margin-bottom: 15px;">Your Friends</h3>
                            <div id="friendsList">
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT u.*, f.id as friendship_id
                                    FROM users u
                                    JOIN friendships f ON (
                                        (f.requester_id = ? AND f.addressee_id = u.id) OR 
                                        (f.addressee_id = ? AND f.requester_id = u.id)
                                    )
                                    WHERE u.id != ? AND f.status = 'accepted'
                                ");
                                $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']]);
                                $friends = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                
                                if (empty($friends)):
                                ?>
                                <p style="color: #65676b; text-align: center; padding: 20px;">You don't have any friends yet. Search for people to connect with!</p>
                                <?php else: ?>
                                    <?php foreach ($friends as $friend): ?>
                                    <div class="friend-item">
                                        <div class="friend-info">
                                            <div class="profile-pic">
                                                <?= strtoupper(substr($friend['first_name'], 0, 1)) ?>
                                            </div>
                                            <div style="margin-left: 12px;">
                                                <h4><?= htmlspecialchars($friend['first_name'] . ' ' . $friend['last_name']) ?></h4>
                                                <p style="color: #65676b; font-size: 14px;">@<?= htmlspecialchars($friend['username']) ?></p>
                                            </div>
                                        </div>
                                        <div class="friend-actions">
                                            <button class="btn-small btn-accept" onclick="openChat(<?= $friend['id'] ?>, '<?= htmlspecialchars($friend['first_name'] . ' ' . $friend['last_name']) ?>')">
                                                <i class="fas fa-comment"></i> Message
                                            </button>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                <?php elseif ($page == 'messages'): ?>
                    <!-- Messages Page -->
                    <div class="post">
                        <h2 style="padding: 20px; margin: 0; border-bottom: 1px solid #e4e6ea;">Messages</h2>
                        <div style="padding: 20px; text-align: center; color: #65676b;">
                            <i class="fas fa-comments" style="font-size: 48px; margin-bottom: 20px; opacity: 0.5;"></i>
                            <h3>Your conversations will appear here</h3>
                            <p>Start a conversation with your friends from the Friends page!</p>
                        </div>
                    </div>
                <?php endif; ?>
            </main>
            
            <!-- Right Sidebar -->
            <aside class="right-sidebar">
                <!-- Friend Requests -->
                <div class="friend-requests">
                    <h3>Friend Requests</h3>
                    <div id="friendRequests">
                        <?php
                        $stmt = $pdo->prepare("
                            SELECT f.id as friendship_id, u.* 
                            FROM friendships f 
                            JOIN users u ON f.requester_id = u.id 
                            WHERE f.addressee_id = ? AND f.status = 'pending'
                        ");
                        $stmt->execute([$_SESSION['user_id']]);
                        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                        if (empty($requests)):
                        ?>
                        <p style="color: #65676b; text-align: center; padding: 20px; font-size: 14px;">No pending friend requests</p>
                        <?php else: ?>
                            <?php foreach ($requests as $request): ?>
                            <div class="request-item" id="request-<?= $request['friendship_id'] ?>">
                                <div class="friend-info">
                                    <div class="profile-pic" style="width: 36px; height: 36px;">
                                        <?= strtoupper(substr($request['first_name'], 0, 1)) ?>
                                    </div>
                                    <div style="margin-left: 10px;">
                                        <h4 style="font-size: 14px;"><?= htmlspecialchars($request['first_name'] . ' ' . $request['last_name']) ?></h4>
                                        <p style="color: #65676b; font-size: 12px;">@<?= htmlspecialchars($request['username']) ?></p>
                                    </div>
                                </div>
                                <div class="friend-actions">
                                    <button class="btn-small btn-accept" onclick="respondToFriendRequest(<?= $request['friendship_id'] ?>, 'accepted')">Accept</button>
                                    <button class="btn-small btn-decline" onclick="respondToFriendRequest(<?= $request['friendship_id'] ?>, 'declined')">Decline</button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Suggested Friends -->
                <div class="friends-list">
                    <h3>People You May Know</h3>
                    <div id="suggestedFriends">
                        <?php
                        $stmt = $pdo->prepare("
                            SELECT u.* FROM users u 
                            WHERE u.id != ? 
                            AND u.id NOT IN (
                                SELECT CASE 
                                    WHEN requester_id = ? THEN addressee_id 
                                    ELSE requester_id 
                                END
                                FROM friendships 
                                WHERE (requester_id = ? OR addressee_id = ?) 
                                AND status IN ('accepted', 'pending')
                            )
                            ORDER BY RAND() 
                            LIMIT 5
                        ");
                        $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']]);
                        $suggestions = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                        foreach ($suggestions as $suggestion):
                        ?>
                        <div class="friend-item" id="suggestion-<?= $suggestion['id'] ?>">
                            <div class="friend-info">
                                <div class="profile-pic" style="width: 36px; height: 36px;">
                                    <?= strtoupper(substr($suggestion['first_name'], 0, 1)) ?>
                                </div>
                                <div style="margin-left: 10px;">
                                    <h4 style="font-size: 14px;"><?= htmlspecialchars($suggestion['first_name'] . ' ' . $suggestion['last_name']) ?></h4>
                                    <p style="color: #65676b; font-size: 12px;">@<?= htmlspecialchars($suggestion['username']) ?></p>
                                </div>
                            </div>
                            <div class="friend-actions">
                                <button class="btn-small btn-accept" onclick="sendFriendRequest(<?= $suggestion['id'] ?>)">
                                    <i class="fas fa-user-plus"></i> Add
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </aside>
        </div>
        
        <!-- Chat Modal -->
        <div class="chat-modal" id="chatModal">
            <div class="chat-header">
                <span id="chatUserName">Chat</span>
                <i class="fas fa-times" onclick="closeChat()" style="cursor: pointer;"></i>
            </div>
            <div class="chat-messages" id="chatMessages"></div>
            <div class="chat-input">
                <input type="text" id="chatInput" placeholder="Type a message..." onkeypress="sendMessageOnEnter(event)">
                <button onclick="sendMessage()"><i class="fas fa-paper-plane"></i></button>
            </div>
        </div>
    <?php endif; ?>
    
    <script>
        let currentChatUser = null;
        let chatInterval = null;
        
        // Toggle between login and register forms
        function toggleForms() {
            const loginForm = document.getElementById('loginForm');
            const registerForm = document.getElementById('registerForm');
            loginForm.classList.toggle('hidden');
            registerForm.classList.toggle('hidden');
        }
        
        // Handle login form
        document.getElementById('loginFormElement')?.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('action', 'login');
            
            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                const alertDiv = document.getElementById('loginAlert');
                if (data.success) {
                    alertDiv.innerHTML = '<div class="alert alert-success">' + data.message + '</div>';
                    setTimeout(() => location.reload(), 1000);
                } else {
                    alertDiv.innerHTML = '<div class="alert alert-error">' + data.message + '</div>';
                }
            })
            .catch(error => {
                console.error('Error:', error);
            });
        });
        
        // Handle register form
        document.getElementById('registerFormElement')?.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('action', 'register');
            
            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                const alertDiv = document.getElementById('registerAlert');
                if (data.success) {
                    alertDiv.innerHTML = '<div class="alert alert-success">' + data.message + '</div>';
                    setTimeout(() => toggleForms(), 2000);
                } else {
                    alertDiv.innerHTML = '<div class="alert alert-error">' + data.message + '</div>';
                }
            })
            .catch(error => {
                console.error('Error:', error);
            });
        });
        
        // Create post
        function createPost() {
            const content = document.getElementById('postContent').value.trim();
            if (!content) return;
            
            const formData = new FormData();
            formData.append('action', 'create_post');
            formData.append('content', content);
            
            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('postContent').value = '';
                    location.reload(); // Refresh to show new post
                } else {
                    alert(data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
            });
        }
        
        // Toggle like on post
        function toggleLike(postId) {
            const formData = new FormData();
            formData.append('action', 'like_post');
            formData.append('post_id', postId);
            
            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const post = document.querySelector(`[data-post-id="${postId}"]`);
                    const likeButton = post.querySelector('.post-action');
                    const likesCount = post.querySelector('.likes-count');
                    
                    if (data.liked) {
                        likeButton.classList.add('liked');
                    } else {
                        likeButton.classList.remove('liked');
                    }
                    
                    likesCount.textContent = data.likes_count;
                }
            })
            .catch(error => {
                console.error('Error:', error);
            });
        }
        
        // Toggle comments section
        function toggleComments(postId) {
            const commentsSection = document.getElementById(`comments-${postId}`);
            commentsSection.classList.toggle('hidden');
        }
        
        // Add comment
        function addComment(event, postId) {
            if (event.key === 'Enter' && event.target.value.trim()) {
                const content = event.target.value.trim();
                
                const formData = new FormData();
                formData.append('action', 'add_comment');
                formData.append('post_id', postId);
                formData.append('content', content);
                
                fetch('index.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        event.target.value = '';
                        location.reload(); // Refresh to show new comment
                    } else {
                        alert(data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                });
            }
        }
        
        // Send friend request
        function sendFriendRequest(userId) {
            const formData = new FormData();
            formData.append('action', 'send_friend_request');
            formData.append('user_id', userId);
            
            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const suggestion = document.getElementById(`suggestion-${userId}`);
                    if (suggestion) {
                        suggestion.innerHTML = '<p style="text-align: center; color: #65676b; font-size: 14px;">Request sent!</p>';
                    }
                } else {
                    alert(data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
            });
        }
        
        // Respond to friend request
        function respondToFriendRequest(friendshipId, response) {
            const formData = new FormData();
            formData.append('action', 'respond_friend_request');
            formData.append('friendship_id', friendshipId);
            formData.append('response', response);
            
            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const requestItem = document.getElementById(`request-${friendshipId}`);
                    if (requestItem) {
                        requestItem.remove();
                    }
                    if (response === 'accepted') {
                        location.reload(); // Refresh to update friends list
                    }
                }
            })
            .catch(error => {
                console.error('Error:', error);
            });
        }
        
        // Search users
        function searchUsers() {
            const query = document.getElementById('userSearch').value.trim();
            if (query.length < 2) {
                document.getElementById('searchResults').innerHTML = '';
                return;
            }
            
            // Simple search simulation - in real app, this would be an AJAX call
            // For demo purposes, we'll show a message
            document.getElementById('searchResults').innerHTML = 
                '<p style="color: #65676b; padding: 10px;">Search functionality would query the database for users matching: "' + query + '"</p>';
        }
        
        // Chat functions
        function openChat(userId, userName) {
            currentChatUser = userId;
            document.getElementById('chatUserName').textContent = userName;
            document.getElementById('chatModal').style.display = 'flex';
            loadMessages();
            
            // Poll for new messages every 3 seconds
            chatInterval = setInterval(loadMessages, 3000);
        }
        
        function closeChat() {
            document.getElementById('chatModal').style.display = 'none';
            currentChatUser = null;
            if (chatInterval) {
                clearInterval(chatInterval);
                chatInterval = null;
            }
        }
        
        function loadMessages() {
            if (!currentChatUser) return;
            
            const formData = new FormData();
            formData.append('action', 'get_messages');
            formData.append('user_id', currentChatUser);
            
            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const messagesContainer = document.getElementById('chatMessages');
                    messagesContainer.innerHTML = '';
                    
                    data.messages.forEach(message => {
                        const messageDiv = document.createElement('div');
                        messageDiv.className = 'message ' + (message.sender_id == currentChatUser ? 'received' : 'sent');
                        messageDiv.innerHTML = `
                            <div class="message-content">
                                ${message.message}
                            </div>
                        `;
                        messagesContainer.appendChild(messageDiv);
                    });
                    
                    messagesContainer.scrollTop = messagesContainer.scrollHeight;
                }
            })
            .catch(error => {
                console.error('Error:', error);
            });
        }
        
        function sendMessage() {
            const input = document.getElementById('chatInput');
            const message = input.value.trim();
            
            if (!message || !currentChatUser) return;
            
            const formData = new FormData();
            formData.append('action', 'send_message');
            formData.append('receiver_id', currentChatUser);
            formData.append('message', message);
            
            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    input.value = '';
                    loadMessages(); // Refresh messages
                } else {
                    alert(data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
            });
        }
        
        function sendMessageOnEnter(event) {
            if (event.key === 'Enter') {
                sendMessage();
            }
        }
        
        // Edit profile placeholder
        function editProfile() {
            alert('Profile editing feature would be implemented here!');
        }
        
        // Delete post placeholder
        function deletePost(postId) {
            if (confirm('Are you sure you want to delete this post?')) {
                // Would implement delete functionality here
                alert('Delete functionality would be implemented here!');
            }
        }
        
        // Search functionality in header
        document.getElementById('searchInput')?.addEventListener('keyup', function(e) {
            if (e.key === 'Enter' && this.value.trim()) {
                alert('Search functionality for: "' + this.value + '" would be implemented here!');
            }
        });
        
        // Auto-resize textarea
        document.getElementById('postContent')?.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = (this.scrollHeight) + 'px';
        });
    </script>
</body>
</html>="location.href='?page=profile'">
                    <i class="fas fa-user-circle"></i>
                    <?= htmlspecialchars($current_user['first_name'] . ' ' . $current_user['last_name']) ?>
                </div>
                <div class="sidebar-item" onclick="location.href='?page=friends'">
                    <i class="fas fa-users"></i>
                    Friends
                </div>
                <div class="sidebar-item" onclick
