<?php
declare(strict_types=1);
header("Content-Type: application/json");
require __DIR__ . "/db.php";
require __DIR__ . "/auth.php";

$userId = require_login($pdo);

// Ensure stats row exists
$pdo->prepare("INSERT IGNORE INTO user_stats (user_id) VALUES (?)")->execute([$userId]);

$stmt = $pdo->prepare("
  SELECT u.username,
         COALESCE(s.credits,0) credits,
         COALESCE(s.best_kills,0) best_kills,
         COALESCE(s.best_time_seconds,0) best_time_seconds,
         COALESCE(s.best_length_ft,0) best_length_ft
  FROM users u
  LEFT JOIN user_stats s ON s.user_id = u.id
  WHERE u.id = ?
");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC) ?: ["username"=>"", "credits"=>0, "best_kills"=>0, "best_time_seconds"=>0, "best_length_ft"=>0];

// Owned premade skins
$skinsStmt = $pdo->prepare("SELECT skin_key FROM user_skins WHERE user_id = ?");
$skinsStmt->execute([$userId]);
$owned = $skinsStmt->fetchAll(PDO::FETCH_COLUMN);

// Custom skins (support multiple schemas)
$custom = [];
try {
  // Prefer skin_json schema (new)
  try {
    $cstmt = $pdo->prepare("SELECT id, name, skin_json, created_at FROM custom_skins WHERE user_id = ? ORDER BY id DESC");
    $cstmt->execute([$userId]);
    while ($row = $cstmt->fetch(PDO::FETCH_ASSOC)) {
      $custom[] = [
        'id' => (int)$row['id'],
        'name' => (string)$row['name'],
        'data' => json_decode((string)$row['skin_json'], true)
      ];
    }
  } catch (Throwable $e) {
    // Fallback: data_json + optional is_deleted
    try {
      $q = "SELECT id, name, data_json, created_at FROM custom_skins WHERE user_id = ?";
      // try add is_deleted filter
      try {
        $test = $pdo->query("SELECT is_deleted FROM custom_skins LIMIT 1");
        $q .= " AND is_deleted = 0";
      } catch (Throwable $e2) {}
      $q .= " ORDER BY id DESC";
      $cstmt = $pdo->prepare($q);
      $cstmt->execute([$userId]);
      while ($row = $cstmt->fetch(PDO::FETCH_ASSOC)) {
        $custom[] = [
          'id' => (int)$row['id'],
          'name' => (string)$row['name'],
          'data' => json_decode((string)$row['data_json'], true)
        ];
      }
    } catch (Throwable $e3) {
      $custom = [];
    }
  }
} catch (Throwable $e) {
  $custom = [];
}

echo json_encode([
  "user" => $user,
  "owned_skins" => $owned,
  "custom_skins" => $custom
]);
