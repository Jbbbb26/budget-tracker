<?php
require_once '../config.php';

$userId = requireLogin();
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'POST required']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$month = $data['month'] ?? date('Y-m');

$stmt = $db->prepare("SELECT name, monthly_budget FROM users WHERE id = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$stmt2 = $db->prepare(
    "SELECT c.name as category, COALESCE(SUM(e.amount), 0) as total
     FROM categories c
     LEFT JOIN expenses e ON e.category_id = c.id 
         AND e.user_id = ? 
         AND DATE_FORMAT(e.expense_date, '%Y-%m') = ?
     GROUP BY c.id, c.name
     HAVING total > 0
     ORDER BY total DESC"
);
$stmt2->bind_param('is', $userId, $month);
$stmt2->execute();
$spending = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt3 = $db->prepare(
    "SELECT COALESCE(SUM(amount), 0) as total 
     FROM expenses WHERE user_id = ? AND DATE_FORMAT(expense_date, '%Y-%m') = ?"
);
$stmt3->bind_param('is', $userId, $month);
$stmt3->execute();
$totalRow = $stmt3->get_result()->fetch_assoc();
$totalSpent = floatval($totalRow['total']);
$monthlyBudget = floatval($user['monthly_budget']);
$remaining = $monthlyBudget - $totalSpent;

$spendingText = '';
foreach ($spending as $item) {
    $spendingText .= "- {$item['category']}: ₱" . number_format($item['total'], 2) . "\n";
}
if (empty($spendingText)) {
    $spendingText = "No expenses recorded yet this month.";
}

$prompt = "You are a friendly financial advisor helping a Filipino college student named {$user['name']} manage their budget.\n\nHere is their financial data for $month:\n- Monthly budget: ₱" . number_format($monthlyBudget, 2) . "\n- Total spent so far: ₱" . number_format($totalSpent, 2) . "\n- Remaining budget: ₱" . number_format($remaining, 2) . "\n- Budget used: " . ($monthlyBudget > 0 ? round(($totalSpent / $monthlyBudget) * 100) : 0) . "%\n\nSpending by category:\n$spendingText\n\nPlease give 3-4 short, practical, friendly recommendations to help this student avoid overspending and save more money.\n\nFormat your response as a JSON array of tip objects like this:\n[\n  {\"icon\": \"ti-bulb\", \"title\": \"Short title\", \"message\": \"Friendly 1-2 sentence tip.\", \"type\": \"info\"}\n]\n\nTypes: success, warning, danger, info. Use Tabler icon names. Return ONLY the JSON array, no other text.";

$apiKey = OPENROUTER_API_KEY;

if (!$apiKey || $apiKey === 'YOUR_OPENROUTER_API_KEY_HERE') {
    $tips = generateFallbackTips($totalSpent, $monthlyBudget, $spending);
    echo json_encode(['tips' => $tips, 'source' => 'fallback_no_key']);
    $db->close();
    exit;
}

$url = 'https://openrouter.ai/api/v1/chat/completions';

$payload = json_encode([
    'model' => 'anthropic/claude-3-haiku',
    'messages' => [
        ['role' => 'user', 'content' => $prompt]
    ],
    'max_tokens' => 800,
    'temperature' => 0.7
]);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey,
        'HTTP-Referer: http://localhost',
        'X-Title: BudgetWise'
    ],
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($httpCode !== 200) {
    $decoded = json_decode($response, true);
    $errorMsg = $decoded['error']['message'] ?? $response;
    echo json_encode([
        'tips' => generateFallbackTips($totalSpent, $monthlyBudget, $spending),
        'debug' => [
            'http_code' => $httpCode,
            'curl_error' => $curlError,
            'api_error' => $errorMsg
        ]
    ]);
    $db->close();
    exit;
}

$result = json_decode($response, true);
$text = $result['choices'][0]['message']['content'] ?? '[]';
$text = preg_replace('/```json|```/', '', $text);
$text = trim($text);

// The model sometimes adds explanatory text before/after the JSON array.
// Pull out just the [...] block so stray text doesn't break json_decode.
if (preg_match('/\[.*\]/s', $text, $matches)) {
    $text = $matches[0];
}

$tips = json_decode($text, true);
$jsonError = json_last_error_msg();

if (!is_array($tips)) {
    error_log("AI tips JSON parse failed ({$jsonError}). Raw model output: " . $text);
    $tips = generateFallbackTips($totalSpent, $monthlyBudget, $spending);
}

if (!empty($tips)) {
    $tipText = json_encode($tips);
    $stmt4 = $db->prepare("INSERT INTO ai_tips (user_id, tip) VALUES (?, ?)");
    $stmt4->bind_param('is', $userId, $tipText);
    $stmt4->execute();
}

echo json_encode(['tips' => $tips]);
$db->close();

function generateFallbackTips($totalSpent, $monthlyBudget, $spending) {
    $pct = $monthlyBudget > 0 ? ($totalSpent / $monthlyBudget) * 100 : 0;
    $tips = [];
    if ($pct >= 90) {
        $tips[] = ['icon' => 'ti-alert-triangle', 'title' => 'Almost out of budget!', 'message' => "You've used " . round($pct) . "% of your budget. Hold off on non-essential purchases for the rest of the month.", 'type' => 'danger'];
    } elseif ($pct >= 70) {
        $tips[] = ['icon' => 'ti-trending-up', 'title' => 'Budget getting tight', 'message' => "You've spent " . round($pct) . "% of your monthly budget. Plan your remaining expenses carefully.", 'type' => 'warning'];
    } else {
        $tips[] = ['icon' => 'ti-star', 'title' => 'Good job!', 'message' => "You've only used " . round($pct) . "% of your budget. Keep it up and try to save the rest!", 'type' => 'success'];
    }
    $tips[] = ['icon' => 'ti-piggy-bank', 'title' => 'Save first', 'message' => 'Set aside 10-20% of your budget as savings at the start of the month before spending.', 'type' => 'info'];
    foreach ($spending as $item) {
        if ($item['category'] === 'Food & Drinks' && $item['total'] > ($monthlyBudget * 0.4)) {
            $tips[] = ['icon' => 'ti-bowl', 'title' => 'High food spending', 'message' => 'Your food expenses are quite high. Try cooking your own meals or finding affordable canteen options on campus.', 'type' => 'warning'];
            break;
        }
    }
    $tips[] = ['icon' => 'ti-bulb', 'title' => 'Track daily', 'message' => "Add your expenses every day while they're fresh. Small daily expenses like coffee and snacks add up quickly!", 'type' => 'info'];
    return $tips;
}
?>