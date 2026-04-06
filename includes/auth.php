<?php
// Helper Functions
function isLoggedIn() { return isset($_SESSION['user_id']); }
function getUserRole() { return $_SESSION['role'] ?? null; }
function redirect($url) { header("Location: $url"); exit; }
function setFlash($type, $msg) { $_SESSION['flash'] = ['type' => $type, 'msg' => $msg]; }

// Handle Auth Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['auth_action'])) {
    $action = $_POST['auth_action'];

    // Registration
    if ($action === 'register') {
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $role = $_POST['role']; // 'customer' or 'seller'
        $status = ($role === 'seller') ? 'pending' : 'active'; // Sellers require approval

        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->rowCount() > 0) {
            setFlash('error', 'Email already exists!');
        } else {
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, status) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$name, $email, $password, $role, $status]);
            setFlash('success', 'Registration successful! Please login.');
            redirect('?page=login');
        }
    }

    // Login
    if ($action === 'login') {
        $email = trim($_POST['email']);
        $password = $_POST['password'];

        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['status'] === 'blocked') {
                setFlash('error', 'Your account has been blocked.');
            } elseif ($user['status'] === 'pending') {
                setFlash('error', 'Your seller account is pending admin approval.');
            } else {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['name'] = $user['name'];
                setFlash('success', 'Welcome back, ' . $user['name']);
                redirect('?page=home');
            }
        } else {
            setFlash('error', 'Invalid email or password.');
        }
    }
}

// Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_destroy();
    session_start();
    setFlash('success', 'Logged out successfully.');
    redirect('?page=login');
}
?>