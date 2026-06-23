<?php
require_once '../config.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? 'list';
$userId = requireLogin();

$db = getDB();

if ($action === 'list' && $method === 'GET') {
    $month = $_GET['month'] ?? date('Y-m');
    $categoryId = $_GET['category'] ?? '';

    $sql = "SELECT e.id, e.amount, e.description, e.expense_date, 
                   c.name as category_name, c.icon, c.color, c.id as category_id
            FROM expenses e
            JOIN categories c ON e.category_id = c.id
            WHERE e.user_id = ? AND DATE_FORMAT(e.expense_date, '%Y-%m') = ?";
    $params = [$userId, $month];
    $types = 'is';

    if ($categoryId) {
        $sql .= " AND e.category_id = ?";
        $params[] = intval($categoryId);
        $types .= 'i';
    }

    $sql .= " ORDER BY e.expense_date DESC, e.created_at DESC";
    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $expenses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['expenses' => $expenses]);
}

elseif ($action === 'add' && $method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $categoryId = intval($data['category_id'] ?? 0);
    $amount = floatval($data['amount'] ?? 0);
    $description = trim($data['description'] ?? '');
    $date = $data['expense_date'] ?? date('Y-m-d');

    if (!$categoryId || $amount <= 0) {
        echo json_encode(['error' => 'Category and amount are required']);
        exit;
    }

    $stmt = $db->prepare("INSERT INTO expenses (user_id, category_id, amount, description, expense_date) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('iidss', $userId, $categoryId, $amount, $description, $date);
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'id' => $db->insert_id]);
    } else {
        echo json_encode(['error' => 'Failed to add expense']);
    }
}

elseif ($action === 'delete' && $method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $expenseId = intval($data['id'] ?? 0);

    $stmt = $db->prepare("DELETE FROM expenses WHERE id = ? AND user_id = ?");
    $stmt->bind_param('ii', $expenseId, $userId);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Expense not found or unauthorized']);
    }
}

elseif ($action === 'summary' && $method === 'GET') {
    $month = $_GET['month'] ?? date('Y-m');

    $stmt = $db->prepare(
        "SELECT c.id, c.name, c.icon, c.color,
                COALESCE(SUM(e.amount), 0) as total,
                COUNT(e.id) as count
         FROM categories c
         LEFT JOIN expenses e ON e.category_id = c.id 
             AND e.user_id = ? 
             AND DATE_FORMAT(e.expense_date, '%Y-%m') = ?
         GROUP BY c.id
         ORDER BY total DESC"
    );
    $stmt->bind_param('is', $userId, $month);
    $stmt->execute();
    $summary = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt2 = $db->prepare(
        "SELECT COALESCE(SUM(amount), 0) as total 
         FROM expenses WHERE user_id = ? AND DATE_FORMAT(expense_date, '%Y-%m') = ?"
    );
    $stmt2->bind_param('is', $userId, $month);
    $stmt2->execute();
    $totalRow = $stmt2->get_result()->fetch_assoc();

    $stmt3 = $db->prepare("SELECT monthly_budget FROM users WHERE id = ?");
    $stmt3->bind_param('i', $userId);
    $stmt3->execute();
    $budgetRow = $stmt3->get_result()->fetch_assoc();

    echo json_encode([
        'categories' => $summary,
        'total_spent' => floatval($totalRow['total']),
        'monthly_budget' => floatval($budgetRow['monthly_budget'])
    ]);
}

elseif ($action === 'recent' && $method === 'GET') {
    $limit = intval($_GET['limit'] ?? 5);
    $stmt = $db->prepare(
        "SELECT e.id, e.amount, e.description, e.expense_date,
                c.name as category_name, c.icon, c.color
         FROM expenses e
         JOIN categories c ON e.category_id = c.id
         WHERE e.user_id = ?
         ORDER BY e.expense_date DESC, e.created_at DESC
         LIMIT ?"
    );
    $stmt->bind_param('ii', $userId, $limit);
    $stmt->execute();
    $recent = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['expenses' => $recent]);
}

$db->close();
?>
