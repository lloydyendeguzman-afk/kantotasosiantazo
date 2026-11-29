<?php
require 'connection.php';
session_start();

header('Content-Type: application/json');

function generateToken() {
    return bin2hex(random_bytes(32));
}

function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

function createSession($conn, $adminId, $remember = false) {
    $token = generateToken();
    $expiresAt = $remember
        ? date('Y-m-d H:i:s', strtotime('+30 days'))
        : date('Y-m-d H:i:s', strtotime('+8 hours'));

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';

    $stmt = $conn->prepare("INSERT INTO admin_sessions (admin_id, token, ip_address, user_agent, expires_at) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$adminId, $token, $ip, $userAgent, $expiresAt]);

    // Update last_login
    $stmt = $conn->prepare("UPDATE admins SET last_login = NOW() WHERE id = ?");
    $stmt->execute([$adminId]);

    return $token;
}

function validateSession($conn, $token) {
    $stmt = $conn->prepare("
        SELECT s.*, a.id as admin_id, a.username, a.email, a.full_name, a.role, a.is_active
        FROM admin_sessions s
        JOIN admins a ON s.admin_id = a.id
        WHERE s.token = ? AND s.expires_at > NOW() AND a.is_active = TRUE
    ");
    $stmt->execute([$token]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function destroySession($conn, $token) {
    $stmt = $conn->prepare("DELETE FROM admin_sessions WHERE token = ?");
    $stmt->execute([$token]);
}

function requireAuth($conn) {
    $token = $_COOKIE['admin_token'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $token = str_replace('Bearer ', '', $token);

    if (!$token) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Authentication required']);
        exit;
    }

    $session = validateSession($conn, $token);
    if (!$session) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Invalid or expired session']);
        exit;
    }

    return $session;
}

function requireAdmin($conn) {
    $session = requireAuth($conn);
    if ($session['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    return $session;
}

function requireManagerOrAdmin($conn) {
    $session = requireAuth($conn);
    if (!in_array($session['role'], ['admin', 'manager'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Manager or admin access required']);
        exit;
    }
    return $session;
}

// Handle different actions
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

switch ($action) {
    case 'login':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Method not allowed']);
            exit;
        }

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);

        if (!$username || !$password) {
            echo json_encode(['success' => false, 'error' => 'Username and password required']);
            exit;
        }

        $stmt = $conn->prepare("SELECT * FROM admins WHERE (username = ? OR email = ?) AND is_active = TRUE");
        $stmt->execute([$username, $username]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$admin || !verifyPassword($password, $admin['password_hash'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Invalid credentials']);
            exit;
        }

        $token = createSession($conn, $admin['id'], $remember);

        // Set cookie
        $cookieExpiry = $remember ? time() + (30 * 24 * 60 * 60) : time() + (8 * 60 * 60);
        setcookie('admin_token', $token, $cookieExpiry, '/', '', true, true);

        echo json_encode([
            'success' => true,
            'token' => $token,
            'admin' => [
                'id' => $admin['id'],
                'username' => $admin['username'],
                'email' => $admin['email'],
                'full_name' => $admin['full_name'],
                'role' => $admin['role']
            ]
        ]);
        break;

    case 'logout':
        $token = $_COOKIE['admin_token'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        $token = str_replace('Bearer ', '', $token);

        if ($token) {
            destroySession($conn, $token);
        }

        setcookie('admin_token', '', time() - 3600, '/', '', true, true);
        echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
        break;

    case 'me':
        $session = requireAuth($conn);
        echo json_encode([
            'success' => true,
            'admin' => [
                'id' => $session['admin_id'],
                'username' => $session['username'],
                'email' => $session['email'],
                'full_name' => $session['full_name'],
                'role' => $session['role']
            ]
        ]);
        break;

    case 'check':
        $token = $_COOKIE['admin_token'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        $token = str_replace('Bearer ', '', $token);

        if (!$token) {
            echo json_encode(['success' => false, 'authenticated' => false]);
            exit;
        }

        $session = validateSession($conn, $token);
        if (!$session) {
            echo json_encode(['success' => false, 'authenticated' => false]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'authenticated' => true,
            'admin' => [
                'id' => $session['admin_id'],
                'username' => $session['username'],
                'email' => $session['email'],
                'full_name' => $session['full_name'],
                'role' => $session['role']
            ]
        ]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
}