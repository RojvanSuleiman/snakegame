<?php
declare(strict_types=1);

header('Content-Type: application/json');
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$userId = require_login($pdo);

$input = json_decode(file_get_contents('php://input'), true);
$roomId = (int)($input['room_id'] ?? 0);
$allowAI = !empty($input['allow_ai']) ? 1 : 0;

if ($roomId <= 0) {
  http_response_code(400);
  echo json_encode(['error' => 'Invalid room']);
  exit;
}

$isAdmin = !empty($_SESSION['is_admin']);
$ownerId = 0;
$updated = false;

// schema owner_id + allow_ai
try {
  $stmt = $pdo->prepare('SELECT owner_id FROM rooms WHERE id = ? LIMIT 1');
  $stmt->execute([$roomId]);
  $ownerId = (int)$stmt->fetchColumn();
  if ($ownerId > 0) {
    if (!$isAdmin && $ownerId !== $userId) {
      http_response_code(403);
      echo json_encode(['error'=>'Not allowed']);
      exit;
    }
    try {
      $pdo->prepare('UPDATE rooms SET allow_ai = ? WHERE id = ?')->execute([$allowAI, $roomId]);
      $updated = true;
    } catch (Throwable $e) {}
  }
} catch (Throwable $e) {}

// schema owner_user_id + ai_enabled
if (!$updated) {
  try {
    $stmt = $pdo->prepare('SELECT owner_user_id FROM rooms WHERE id = ? LIMIT 1');
    $stmt->execute([$roomId]);
    $ownerId = (int)$stmt->fetchColumn();
    if ($ownerId > 0) {
      if (!$isAdmin && $ownerId !== $userId) {
        http_response_code(403);
        echo json_encode(['error'=>'Not allowed']);
        exit;
      }
      $pdo->prepare('UPDATE rooms SET ai_enabled = ? WHERE id = ?')->execute([$allowAI, $roomId]);
      $updated = true;
    }
  } catch (Throwable $e) {}
}

if (!$updated) {
  http_response_code(500);
  echo json_encode(['error'=>'Could not update AI setting']);
  exit;
}

if (isset($_SESSION['room_id']) && (int)$_SESSION['room_id'] === $roomId) {
  $_SESSION['room_allow_ai'] = $allowAI;
}

echo json_encode(['ok'=>true, 'allow_ai'=>$allowAI]);
