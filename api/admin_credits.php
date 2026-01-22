<?php
declare(strict_types=1);
header('Content-Type: application/json');
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

require_admin($pdo);
$input = json_decode(file_get_contents('php://input'), true);
$userId = (int)($input['user_id'] ?? 0);
$credits = (int)($input['credits'] ?? 0);

if ($userId <= 0) {
  http_response_code(400);
  echo json_encode(['error'=>'Invalid user']);
  exit;
}
if ($credits < 0 || $credits > 100000000) {
  http_response_code(400);
  echo json_encode(['error'=>'Invalid credits']);
  exit;
}

$pdo->prepare('INSERT IGNORE INTO user_stats (user_id) VALUES (?)')->execute([$userId]);
$pdo->prepare('UPDATE user_stats SET credits = ? WHERE user_id = ?')->execute([$credits, $userId]);

echo json_encode(['ok'=>true]);
