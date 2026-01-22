<?php
declare(strict_types=1);
header("Content-Type: application/json");
require __DIR__ . "/db.php";
require __DIR__ . "/auth.php";

$userId = require_login($pdo);
$input = json_decode(file_get_contents("php://input"), true);
$skinKey = (string)($input["skin_key"] ?? "");

$allowed = ["kurdistan"];
if (!in_array($skinKey, $allowed, true)) {
  http_response_code(400);
  echo json_encode(["error" => "Invalid skin"]);
  exit;
}

$COST = 200;

try {
  // already owned?
  $chk = $pdo->prepare("SELECT 1 FROM user_skins WHERE user_id = ? AND skin_key = ? LIMIT 1");
  $chk->execute([$userId, $skinKey]);
  if ($chk->fetchColumn()) {
    echo json_encode(["ok"=>true, "owned"=>true]);
    exit;
  }

  $pdo->beginTransaction();
  $pdo->prepare("INSERT IGNORE INTO user_stats (user_id) VALUES (?)")->execute([$userId]);

  $credits = $pdo->prepare("SELECT credits FROM user_stats WHERE user_id = ? FOR UPDATE");
  $credits->execute([$userId]);
  $cur = (int)$credits->fetchColumn();

  if ($cur < $COST) {
    $pdo->rollBack();
    http_response_code(400);
    echo json_encode(["error" => "Not enough credits"]);
    exit;
  }

  // Insert purchase (schema-safe)
  try {
    $pdo->prepare("INSERT INTO user_skins (user_id, skin_key, purchased_at) VALUES (?,?,NOW())")
        ->execute([$userId, $skinKey]);
  } catch (Throwable $e) {
    $pdo->prepare("INSERT INTO user_skins (user_id, skin_key) VALUES (?,?)")
        ->execute([$userId, $skinKey]);
  }

  $pdo->prepare("UPDATE user_stats SET credits = credits - ? WHERE user_id = ?")->execute([$COST, $userId]);
  $pdo->commit();

  echo json_encode(["ok" => true]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  http_response_code(500);
  echo json_encode(["error" => "DB error"]);
}
