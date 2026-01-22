<?php
declare(strict_types=1);
header('Content-Type: application/json');

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$userId = require_login($pdo);
$roomId = (int)($_SESSION['room_id'] ?? 0);
if ($roomId <= 0) {
  http_response_code(400);
  echo json_encode(['error' => 'Not in a room']);
  exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$pelletId = (int)($input['pellet_id'] ?? 0);
if ($pelletId <= 0) {
  http_response_code(400);
  echo json_encode(['error' => 'Invalid pellet_id']);
  exit;
}

try {
  $stmt = $pdo->prepare('DELETE FROM room_pellets WHERE id = ? AND room_id = ?');
  $stmt->execute([$pelletId, $roomId]);
  echo json_encode(['ok' => true]);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['error' => 'DB error']);
}
