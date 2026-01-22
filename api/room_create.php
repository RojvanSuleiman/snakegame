<?php
declare(strict_types=1);
header('Content-Type: application/json');
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$userId = require_login($pdo);
$input = json_decode(file_get_contents('php://input'), true);

$pass = preg_replace('/\D+/', '', (string)($input['password'] ?? ''));
$allowAI = !empty($input['allow_ai']) ? 1 : 0;

if (!preg_match('/^[0-9]{6,}$/', $pass)) {
  http_response_code(400);
  echo json_encode(['error' => 'Password must be at least 6 digits']);
  exit;
}

// One room per user: delete any previous rooms by this owner (support multiple schemas)
// Do this best-effort; if a schema doesn't exist the query will fail and we ignore it.
try { $pdo->prepare('DELETE FROM room_players WHERE room_id IN (SELECT id FROM rooms WHERE owner_id = ?)')->execute([$userId]); } catch (Throwable $e) {}
try { $pdo->prepare('DELETE FROM rooms WHERE owner_id = ?')->execute([$userId]); } catch (Throwable $e) {}

try { $pdo->prepare('DELETE FROM room_players WHERE room_id IN (SELECT id FROM rooms WHERE owner_user_id = ?)')->execute([$userId]); } catch (Throwable $e) {}
try { $pdo->prepare('DELETE FROM rooms WHERE owner_user_id = ?')->execute([$userId]); } catch (Throwable $e) {}

try {
  $roomId = 0;

  // Try newest schema (fingerprint + hash)
  try {
    $fingerprint = hash('sha256', $pass);
    $passHash = password_hash($pass, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT INTO rooms (owner_id, password_fingerprint, password_hash, allow_ai, created_at, last_active_at) VALUES (?,?,?,?,NOW(),NOW())');
    $stmt->execute([$userId, $fingerprint, $passHash, $allowAI]);
    $roomId = (int)$pdo->lastInsertId();
  } catch (Throwable $e1) {
    // Try alternate schema (owner_user_id, password, ai_enabled)
    try {
      $stmt = $pdo->prepare('INSERT INTO rooms (owner_user_id, password, ai_enabled, created_at) VALUES (?,?,?,NOW())');
      $stmt->execute([$userId, $pass, $allowAI]);
      $roomId = (int)$pdo->lastInsertId();
    } catch (Throwable $e2) {
      // Try simplest schema (owner_id, password, allow_ai)
      $stmt = $pdo->prepare('INSERT INTO rooms (owner_id, password, allow_ai, created_at) VALUES (?,?,?,NOW())');
      $stmt->execute([$userId, $pass, $allowAI]);
      $roomId = (int)$pdo->lastInsertId();
    }
  }

  if ($roomId <= 0) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to create room']);
    exit;
  }

  // Best-effort: join owner in room_players if table exists (support multiple schemas)
  $joined = false;
  try {
    $pdo->prepare('INSERT IGNORE INTO room_players (room_id, user_id, joined_at) VALUES (?,?,NOW())')->execute([$roomId, $userId]);
    $joined = true;
  } catch (Throwable $e) {}
  if (!$joined) {
    try {
      $pdo->prepare('INSERT INTO room_players (room_id, user_id, state_json) VALUES (?,?,?) ON DUPLICATE KEY UPDATE state_json = VALUES(state_json), updated_at = CURRENT_TIMESTAMP')
        ->execute([$roomId, $userId, json_encode(['alive'=>true])]);
    } catch (Throwable $e) {}
  }

  $_SESSION['room_id'] = $roomId;
  $_SESSION['room_allow_ai'] = $allowAI;

  echo json_encode(['ok' => true, 'room_id' => $roomId]);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['error' => 'DB error']);
}
