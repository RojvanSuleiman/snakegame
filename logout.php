<?php
declare(strict_types=1);

session_start();

$userId = (int)($_SESSION['user_id'] ?? 0);
$roomId = (int)($_SESSION['room_id'] ?? 0);

if ($userId > 0 && $roomId > 0) {
  // Best-effort DB cleanup on logout (do not let failures block logout)
  try {
    $DB_HOST = "localhost";
    $DB_NAME = "snake_game";
    $DB_USER = "root";
    $DB_PASS = "";

    $pdo = new PDO(
      "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
      $DB_USER,
      $DB_PASS,
      [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Remove user from room
    try { $pdo->prepare('DELETE FROM room_players WHERE room_id = ? AND user_id = ?')->execute([$roomId, $userId]); } catch (Throwable $e) {}

    // If room is empty of real users, delete it (NPCs don't count)
    try {
      $st = $pdo->prepare('SELECT COUNT(*) FROM room_players WHERE room_id = ?');
      $st->execute([$roomId]);
      $left = (int)$st->fetchColumn();

      if ($left <= 0) {
        try { $pdo->prepare('DELETE FROM room_pellets WHERE room_id = ?')->execute([$roomId]); } catch (Throwable $e) {}
        try { $pdo->prepare('DELETE FROM room_players WHERE room_id = ?')->execute([$roomId]); } catch (Throwable $e) {}
        try { $pdo->prepare('DELETE FROM rooms WHERE id = ?')->execute([$roomId]); } catch (Throwable $e) {}
      }
    } catch (Throwable $e) {}
  } catch (Throwable $e) {
    // ignore
  }
}

// Destroy session and go back to login
session_destroy();
header("Location: login.php");
exit;
