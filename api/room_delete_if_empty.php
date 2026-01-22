<?php
require_once "../db.php"; // use your existing DB connection

$data = json_decode(file_get_contents("php://input"), true);
$roomId = $data["room_id"] ?? null;

if (!$roomId) {
  http_response_code(400);
  exit;
}

// count ONLY real players (NPCs ignored)
$stmt = $pdo->prepare("
  SELECT COUNT(*) 
  FROM players 
  WHERE room_id = ? AND is_npc = 0
");
$stmt->execute([$roomId]);
$realCount = (int)$stmt->fetchColumn();

if ($realCount === 0) {
  // delete room
  $pdo->prepare("DELETE FROM rooms WHERE id = ?")->execute([$roomId]);
  // cleanup players just in case
  $pdo->prepare("DELETE FROM players WHERE room_id = ?")->execute([$roomId]);
}

echo json_encode(["ok" => true]);
