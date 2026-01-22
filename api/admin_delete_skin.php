<?php
declare(strict_types=1);
header('Content-Type: application/json');
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

require_admin($pdo);
$input = json_decode(file_get_contents('php://input'), true);
$skinId = (int)($input['skin_id'] ?? 0);
if ($skinId <= 0) {
  http_response_code(400);
  echo json_encode(['error' => 'Invalid skin']);
  exit;
}

try {
  // Try soft delete if column exists
  try {
    $pdo->prepare('UPDATE custom_skins SET is_deleted = 1 WHERE id = ?')->execute([$skinId]);
    echo json_encode(['ok' => true]);
    exit;
  } catch (Throwable $e) {
    // Fallback hard delete
    $pdo->prepare('DELETE FROM custom_skins WHERE id = ?')->execute([$skinId]);
    echo json_encode(['ok' => true]);
    exit;
  }
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['error' => 'DB error']);
}
