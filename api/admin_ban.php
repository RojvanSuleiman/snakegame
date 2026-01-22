<?php
declare(strict_types=1);
header('Content-Type: application/json');
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

require_admin($pdo);

$input = json_decode(file_get_contents('php://input'), true);
$userId = (int)($input['user_id'] ?? 0);
$mode = (string)($input['mode'] ?? ''); // temp|perm|unban
$hours = (int)($input['hours'] ?? 0);
$reason = (string)($input['reason'] ?? '');

if ($userId <= 0) {
  http_response_code(400);
  echo json_encode(['error'=>'Invalid user']);
  exit;
}

try {
  if ($mode === 'unban') {
    $pdo->prepare('DELETE FROM user_bans WHERE user_id = ?')->execute([$userId]);
    echo json_encode(['ok'=>true]);
    exit;
  }

  if ($mode === 'perm') {
    // Permanent ban = banned_until NULL (works with old schema)
    $pdo->prepare('REPLACE INTO user_bans (user_id, banned_until, reason) VALUES (?, NULL, ?)')
        ->execute([$userId, $reason]);
    echo json_encode(['ok'=>true]);
    exit;
  }

  if ($mode === 'temp') {
    if ($hours <= 0 || $hours > 8760) {
      http_response_code(400);
      echo json_encode(['error'=>'Invalid hours']);
      exit;
    }
    $pdo->prepare('REPLACE INTO user_bans (user_id, banned_until, reason) VALUES (?, DATE_ADD(NOW(), INTERVAL ? HOUR), ?)')
        ->execute([$userId, $hours, $reason]);
    echo json_encode(['ok'=>true]);
    exit;
  }

  http_response_code(400);
  echo json_encode(['error'=>'Invalid mode']);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['error'=>'DB error']);
}
