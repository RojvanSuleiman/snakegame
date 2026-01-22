<?php
declare(strict_types=1);
header("Content-Type: application/json");
require __DIR__ . "/db.php";
require __DIR__ . "/auth.php";

$userId = require_login($pdo);
$input = json_decode(file_get_contents("php://input"), true);

$mode = (string)($input['mode'] ?? 'online'); // 'single' or 'online'

$kills = max(0, (int)($input["kills"] ?? 0));
$time  = max(0, (int)($input["time_seconds"] ?? 0));
$len   = max(0, (int)($input["length_ft"] ?? 0));

$pdo->beginTransaction();

// ensure stats row
$pdo->prepare("INSERT IGNORE INTO user_stats (user_id) VALUES (?)")->execute([$userId]);

// add credits = kills
$pdo->prepare("UPDATE user_stats SET credits = credits + ? WHERE user_id = ?")->execute([$kills, $userId]);

if ($mode === 'single') {
  // Single player (NPC) should NOT update best_* (no global leaderboard impact)
  $pdo->prepare("UPDATE user_stats SET last_kills = ?, last_time_seconds = ?, last_length_ft = ? WHERE user_id = ?")
      ->execute([$kills, $time, $len, $userId]);
} else {
  // Online / real-user sessions update best_* and leaderboard
  $pdo->prepare("
    UPDATE user_stats
    SET last_kills = ?, last_time_seconds = ?, last_length_ft = ?,
        best_kills = GREATEST(best_kills, ?),
        best_time_seconds = GREATEST(best_time_seconds, ?),
        best_length_ft = GREATEST(best_length_ft, ?)
    WHERE user_id = ?
  ")->execute([$kills, $time, $len, $kills, $time, $len, $userId]);
}

$pdo->commit();

echo json_encode(["ok" => true]);
