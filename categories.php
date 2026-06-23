<?php
require_once '../config.php';
$userId = requireLogin();
$db = getDB();

$stmt = $db->prepare("SELECT * FROM categories ORDER BY name");
$stmt->execute();
$categories = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
echo json_encode(['categories' => $categories]);
$db->close();
?>
