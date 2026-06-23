<?php
require_once '../config.php';

$action = $_GET['action'] ?? '';

if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $name = trim($data['name'] ?? '');
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';
    $budget = floatval($data['monthly_budget'] ?? 0);

    if (!$name || !$email || !$password) {
        echo json_encode(['error' => 'All fields are required']);
        exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['error' => 'Invalid email address']);
        exit;
    }

    $db = getDB();
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        echo json_encode(['error' => 'Email already registered']);
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $db->prepare("INSERT INTO users (name, email, password, monthly_budget) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('sssd', $name, $email, $hash, $budget);
    if ($stmt->execute()) {
        $userId = $db->insert_id;
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $name;
        echo json_encode(['success' => true, 'user' => ['id' => $userId, 'name' => $name, 'email' => $email, 'monthly_budget' => $budget]]);
    } else {
        echo json_encode(['error' => 'Registration failed']);
    }
    $db->close();
}

elseif ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';

    if (!$email || !$password) {
        echo json_encode(['error' => 'Email and password required']);
        exit;
    }

    $db = getDB();
    $stmt = $db->prepare("SELECT id, name, email, password, monthly_budget FROM users WHERE email = ?");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();

    if ($result && password_verify($password, $result['password'])) {
        $_SESSION['user_id'] = $result['id'];
        $_SESSION['user_name'] = $result['name'];
        unset($result['password']);
        echo json_encode(['success' => true, 'user' => $result]);
    } else {
        echo json_encode(['error' => 'Invalid email or password']);
    }
    $db->close();
}

elseif ($action === 'logout') {
    session_destroy();
    echo json_encode(['success' => true]);
}

elseif ($action === 'me') {
    $userId = requireLogin();
    $db = getDB();
    $stmt = $db->prepare("SELECT id, name, email, monthly_budget, created_at FROM users WHERE id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    echo json_encode(['user' => $user]);
    $db->close();
}

elseif ($action === 'update_budget' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = requireLogin();
    $data = json_decode(file_get_contents('php://input'), true);
    $budget = floatval($data['monthly_budget'] ?? 0);

    $db = getDB();
    $stmt = $db->prepare("UPDATE users SET monthly_budget = ? WHERE id = ?");
    $stmt->bind_param('di', $budget, $userId);
    $stmt->execute();
    echo json_encode(['success' => true, 'monthly_budget' => $budget]);
    $db->close();
}

else {
    echo json_encode(['error' => 'Invalid action']);
}
?>
