<?php
declare(strict_types=1);
header('Content-Type: application/json');

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$userId = require_login($pdo);
$roomId = (int)($_SESSION['room_id'] ?? 0);

// Clear session room state early (even if DB ops fail)
unset($_SESSION['room_id'], $_SESSION['room_allow_ai'], $_SESSION['room_owner_id']);

if ($roomId > 0) {
  try {
    // Remove this real user from the room
    $pdo->prepare('DELETE FROM room_players WHERE room_id = ? AND user_id = ?')->execute([$roomId, $userId]);
  } catch (Throwable $e) {}

  // If no real users remain, delete the room (NPCs are not stored in DB)
  try {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM room_players WHERE room_id = ?');
    $stmt->execute([$roomId]);
    $realUsersLeft = (int)$stmt->fetchColumn();

    if ($realUsersLeft <= 0) {
      // Best-effort cleanup of room related tables
      try { $pdo->prepare('DELETE FROM room_pellets WHERE room_id = ?')->execute([$roomId]); } catch (Throwable $e) {}
      try { $pdo->prepare('DELETE FROM room_players WHERE room_id = ?')->execute([$roomId]); } catch (Throwable $e) {}
      try { $pdo->prepare('DELETE FROM rooms WHERE id = ?')->execute([$roomId]); } catch (Throwable $e) {}
    }
  } catch (Throwable $e) {}
}

echo json_encode(['ok' => true]);
